<?php

namespace Tests\Feature;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\IssueChangeLog;
use App\Models\IssueImportReceipt;
use App\Models\User;
use App\Services\IssueImport\IssueImportDrafts;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 課題の取り込み（docs/product/issue-import.md）。
 */
class IssueImportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function example(): array
    {
        return json_decode((string) file_get_contents(resource_path('issue-import/example.json')), true);
    }

    private function previewToken(User $user, string $content): string
    {
        $response = $this->actingAs($user)->post(route('issues.import.preview'), ['content' => $content]);
        $response->assertSessionHasNoErrors()->assertRedirect();
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query['token'];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function encode(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    public function test_guests_cannot_import(): void
    {
        $this->get(route('issues.import.create'))->assertRedirect(route('login'));
        $this->post(route('issues.import.store'), ['token' => str_repeat('a', 40)])->assertRedirect(route('login'));
    }

    public function test_the_documented_example_is_the_bundled_example(): void
    {
        preg_match('/```json\n(.*?)\n```/s', (string) file_get_contents(base_path('docs/product/issue-import.md')), $match);

        $this->assertSame($this->example(), json_decode($match[1], true));
    }

    public function test_the_example_previews_and_registers_parents_and_children(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->encode($this->example()));

        $this->actingAs($user)->get(route('issues.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Issues/Import')
                ->where('importErrors', [])
                ->where('summary.total', 2)
                ->where('summary.parentCount', 1)
                ->where('summary.childCount', 1)
                ->where('summary.tree.0.title', '技術資料を整理する')
                ->where('summary.tree.0.children.0.dueOn', '2026-12-18'));

        $this->actingAs($user)->post(route('issues.import.store'), ['token' => $token])
            ->assertRedirect(route('issues.index'))
            ->assertSessionHasNoErrors();

        $parent = Issue::query()->where('user_id', $user->id)->where('title', '技術資料を整理する')->sole();
        $child = Issue::query()->where('user_id', $user->id)->where('title', '通信経路を図にする')->sole();
        $this->assertSame(['CD-000001', 'CD-000002'], [$parent->issue_key, $child->issue_key]);
        $this->assertSame([IssueStatus::Ongoing, $parent->id, 90], [$parent->status, $child->parent_issue_id, $child->estimate_minutes]);
        // 書いていない項目は空のまま。カテゴリーは未分類。
        $this->assertNull($parent->due_on);
        $this->assertNull($parent->life_area_id);
        $this->assertSame(2, IssueChangeLog::query()->where('action', IssueChangeLog::ACTION_CREATED)->count());
        $this->assertNull(app(IssueImportDrafts::class)->get($user, $token));
    }

    public function test_children_written_before_their_parent_are_attached(): void
    {
        $user = User::factory()->create();
        $data = $this->example();
        $data['issues'] = array_reverse($data['issues']);

        $this->actingAs($user)->post(route('issues.import.store'), ['token' => $this->previewToken($user, $this->encode($data))])
            ->assertSessionHasNoErrors();

        $parent = Issue::query()->where('title', '技術資料を整理する')->sole();
        $this->assertSame($parent->id, Issue::query()->where('title', '通信経路を図にする')->sole()->parent_issue_id);
        $this->assertSame('CD-000001', $parent->issue_key);
    }

    public function test_a_csv_file_can_be_uploaded(): void
    {
        $user = User::factory()->create();
        $csv = "key,parent,title,status\nweb,,サイトを直す,進行中\n,web,ボタンの色を変える,未着手\n";

        $response = $this->actingAs($user)->post(route('issues.import.preview'), [
            'file' => UploadedFile::fake()->createWithContent('issues.csv', $csv),
        ]);
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

        $this->actingAs($user)->post(route('issues.import.store'), ['token' => $query['token']])->assertSessionHasNoErrors();
        $this->assertSame(2, Issue::query()->where('user_id', $user->id)->count());
    }

    public function test_invalid_files_list_problems_and_register_nothing(): void
    {
        $user = User::factory()->create();
        $data = $this->example();
        $data['issues'][1]['status'] = '終わった';
        $token = $this->previewToken($user, $this->encode($data));

        $this->actingAs($user)->get(route('issues.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page->where('summary', null)->has('importErrors', 1));

        $this->actingAs($user)->post(route('issues.import.store'), ['token' => $token])->assertSessionHasErrors('token');
        $this->assertSame(0, Issue::query()->count());
    }

    public function test_the_same_draft_registers_only_once(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->encode($this->example()));

        $this->actingAs($user)->post(route('issues.import.store'), ['token' => $token])->assertSessionHasNoErrors();
        // 二重クリック・やり直し（下書きはもう消えている）。
        $this->actingAs($user)->post(route('issues.import.store'), ['token' => $token])
            ->assertRedirect(route('issues.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Issue::query()->count());
        $this->assertSame(1, IssueImportReceipt::query()->where('user_id', $user->id)->count());
    }

    public function test_one_users_draft_cannot_be_used_by_another_and_keys_are_per_user(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        Issue::factory()->create(['user_id' => $other->id, 'issue_key' => 'CD-000001']);
        $token = $this->previewToken($owner, $this->encode($this->example()));

        $this->actingAs($other)->post(route('issues.import.store'), ['token' => $token])->assertSessionHasErrors('token');
        $this->assertSame(0, Issue::query()->where('user_id', $owner->id)->count());

        $this->actingAs($owner)->post(route('issues.import.store'), ['token' => $token])->assertSessionHasNoErrors();
        $this->assertSame(['CD-000001', 'CD-000002'], Issue::query()->where('user_id', $owner->id)->orderBy('issue_key')->pluck('issue_key')->all());
    }

    public function test_a_failure_while_registering_leaves_nothing(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->encode($this->example()));

        // 2 件目（子）を作るときに DB の制約違反が起きた場合を再現する。
        Issue::creating(function (Issue $issue): void {
            if ($issue->parent_issue_id !== null) {
                throw new QueryException('mysql', 'insert into issues', [], new \RuntimeException('Deadlock'));
            }
        });

        $this->actingAs($user)->post(route('issues.import.store'), ['token' => $token])
            ->assertSessionHasErrors(['token' => '登録できませんでした（何も登録していません）。中身を確かめて、もう一度読み込んでください。']);

        $this->assertSame(0, Issue::query()->count());
        $this->assertSame(0, IssueImportReceipt::query()->count());
        $this->assertNotNull(app(IssueImportDrafts::class)->get($user, $token));
    }

    public function test_an_expired_draft_asks_to_load_again(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->encode($this->example()));
        app(IssueImportDrafts::class)->forget($user, $token);

        $this->actingAs($user)->get(route('issues.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page->where('expired', true)->where('summary', null));
        $this->actingAs($user)->post(route('issues.import.store'), ['token' => $token])->assertSessionHasErrors('token');
        $this->assertSame(0, IssueImportReceipt::query()->count());
    }
}
