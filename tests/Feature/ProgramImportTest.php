<?php

namespace Tests\Feature;

use App\Enums\ProgramVersionStatus;
use App\Enums\ProgressionMode;
use App\Models\Program;
use App\Models\ProgramStepItem;
use App\Models\RoutineItem;
use App\Models\User;
use App\Services\PlanImport\PlanImportDrafts;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 計画の取り込み（docs/product/plan-import.md）。
 */
class ProgramImportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function example(): array
    {
        return json_decode((string) file_get_contents(resource_path('plan-import/example.json')), true);
    }

    /**
     * プレビューまで進め、その token を返す。
     *
     * @param  array<string, mixed>  $plan
     */
    private function previewToken(User $user, array $plan): string
    {
        $response = $this->actingAs($user)->post(route('programs.import.preview'), [
            'content' => json_encode($plan, JSON_UNESCAPED_UNICODE),
        ]);
        $response->assertSessionHasNoErrors()->assertRedirect();
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query['token'];
    }

    public function test_guests_cannot_import(): void
    {
        $this->get(route('programs.import.create'))->assertRedirect(route('login'));
        $this->post(route('programs.import.preview'), ['content' => '{}'])->assertRedirect(route('login'));
        $this->post(route('programs.import.store'), ['token' => str_repeat('a', 40), 'mode' => 'new'])->assertRedirect(route('login'));
    }

    public function test_the_import_page_offers_the_example_for_ai(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('programs.import.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Programs/Import')
                ->where('summary', null)
                ->where('planErrors', [])
                ->where('example', fn (string $example): bool => str_contains($example, '"format": "clear-dawn-plan"')),
            );
    }

    public function test_the_documented_example_is_the_bundled_example(): void
    {
        preg_match('/```json\n(.*?)\n```/s', (string) file_get_contents(base_path('docs/product/plan-import.md')), $match);

        $this->assertSame($this->example(), json_decode($match[1], true));
    }

    public function test_the_example_previews_and_imports_as_a_program(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->example());

        $this->actingAs($user)
            ->get(route('programs.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('token', $token)
                ->where('planErrors', [])
                ->where('summary.name', 'ヴァイオリン復帰（例・2週）')
                ->where('summary.weekCount', 2)
                ->where('summary.days.0.when', '毎週月曜')
                ->where('summary.items.created', 1)
                ->where('summary.existingProgram', null),
            );

        $response = $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new']);

        $program = Program::query()->where('user_id', $user->id)->sole();
        $response->assertRedirect(route('programs.roadmap', $program));

        $version = $program->versions()->sole();
        $this->assertSame(1, $version->version_number);
        $this->assertSame(ProgramVersionStatus::Active, $version->status);
        $this->assertSame('2026-07-27', $version->starts_on->toDateString());
        $this->assertSame(1, $version->phases()->count());
        $this->assertSame(['2026-07-27', '2026-08-03'], $version->weeks()->orderBy('week_number')->get()->map(fn ($week) => $week->starts_on->toDateString())->all());
        $this->assertSame(1, $version->constraints()->count());

        $day = $version->dayTemplates()->sole();
        $this->assertSame(1, $day->fixed_weekday);
        $stepItem = ProgramStepItem::query()->sole();
        $this->assertSame('bpm', $stepItem->load_unit);
        $this->assertSame(ProgressionMode::Weekly, $stepItem->progression_mode);
        $this->assertSame(2, $stepItem->weekPrescriptions()->count());
        $this->assertSame('音階', RoutineItem::query()->where('user_id', $user->id)->sole()->name);

        // 使い終わった下書きは消す。
        $this->assertNull(app(PlanImportDrafts::class)->get($user, $token));
    }

    public function test_a_json_file_can_be_uploaded(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent('plan.json', json_encode($this->example(), JSON_UNESCAPED_UNICODE));

        $this->actingAs($user)
            ->post(route('programs.import.preview'), ['file' => $file])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    public function test_text_that_is_not_json_is_rejected_before_preview(): void
    {
        $this->actingAs(User::factory()->create())
            ->from(route('programs.import.create'))
            ->post(route('programs.import.preview'), ['content' => "以下が計画です\n{ \"format\": "])
            ->assertSessionHasErrors('content')
            ->assertRedirect(route('programs.import.create'));
    }

    public function test_invalid_plans_list_every_problem_and_cannot_be_stored(): void
    {
        $user = User::factory()->create();
        $plan = $this->example();
        $plan['days'][0]['steps'][0]['items'][0]['item'] = 'scal';
        unset($plan['days'][0]['weekday']);

        $token = $this->previewToken($user, $plan);

        $this->actingAs($user)
            ->get(route('programs.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary', null)
                ->where('planErrors', [
                    'days[0].weekday: 曜日固定の DAY は、曜日を 1（月）〜7（日）で書いてください',
                    'days[0].steps[0].items[0].item: "scal" という種目は items にありません',
                ]),
            );

        $this->actingAs($user)
            ->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new'])
            ->assertSessionHasErrors('token');
        $this->assertSame(0, Program::query()->count());
    }

    public function test_existing_routine_items_are_reused_ignoring_spaces_and_width(): void
    {
        $user = User::factory()->create();
        $existing = RoutineItem::factory()->create(['user_id' => $user->id, 'name' => '音階']);
        $plan = $this->example();
        $plan['items'][0]['name'] = ' 音階 ';

        $token = $this->previewToken($user, $plan);
        $this->actingAs($user)->get(route('programs.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page->where('summary.items.reused', 1)->where('summary.items.created', 0));

        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new']);

        $this->assertSame(1, RoutineItem::query()->where('user_id', $user->id)->count());
        $this->assertSame($existing->id, ProgramStepItem::query()->sole()->routine_item_id);
    }

    public function test_a_same_named_program_gets_a_new_version_and_keeps_the_old_one(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $this->previewToken($user, $this->example()), 'mode' => 'new']);
        $program = Program::query()->sole();
        $firstVersion = $program->versions()->sole();

        $token = $this->previewToken($user, $this->example());
        $this->actingAs($user)->get(route('programs.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page->where('summary.existingProgram.id', $program->id));

        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'version'])
            ->assertRedirect(route('programs.roadmap', $program));

        $this->assertSame(1, Program::query()->count());
        $this->assertSame([1, 2], $program->versions()->reorder('version_number')->pluck('version_number')->all());
        $this->assertSame(ProgramVersionStatus::Superseded, $firstVersion->fresh()->status);
        $this->assertSame(ProgramVersionStatus::Active, $program->activeVersion()->sole()->status);
        // 旧版の中身は残る。
        $this->assertSame(1, $firstVersion->dayTemplates()->count());
    }

    public function test_a_same_named_program_can_be_added_separately(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $this->previewToken($user, $this->example()), 'mode' => 'new']);
        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $this->previewToken($user, $this->example()), 'mode' => 'new']);

        $this->assertSame(
            ['ヴァイオリン復帰（例・2週）', 'ヴァイオリン復帰（例・2週）（2）'],
            Program::query()->orderBy('created_at')->orderBy('name')->pluck('name')->all(),
        );
    }

    public function test_one_users_preview_cannot_be_used_by_another(): void
    {
        $owner = User::factory()->create();
        $token = $this->previewToken($owner, $this->example());

        $this->actingAs(User::factory()->create())
            ->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new'])
            ->assertSessionHasErrors('token');
        $this->assertSame(0, Program::query()->count());
    }

    public function test_an_expired_preview_asks_to_load_again(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->example());
        app(PlanImportDrafts::class)->forget($user, $token);

        $this->actingAs($user)->get(route('programs.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page->where('expired', true)->where('token', null)->where('summary', null));
    }

    public function test_a_database_failure_while_registering_leaves_nothing_and_explains(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->example());

        // 登録の途中で DB の制約違反が起きた場合（検証をすり抜けたもの）を再現する。
        RoutineItem::creating(function (): void {
            throw new QueryException('mysql', 'insert into routine_items', [], new \RuntimeException('Data too long'));
        });

        $this->actingAs($user)
            ->from(route('programs.import.create', ['token' => $token]))
            ->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new'])
            ->assertSessionHasErrors(['token' => '登録できませんでした（何も登録していません）。中身を確かめて、もう一度読み込んでください。']);

        $this->assertSame(0, Program::query()->count());
        $this->assertSame(0, RoutineItem::query()->count());
        // 下書きは残す（直さずにもう一度押しても同じ結果になるだけで、消すと読み込み直しが必要になる）。
        $this->assertNotNull(app(PlanImportDrafts::class)->get($user, $token));
    }
}
