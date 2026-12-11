<?php

namespace Tests\Feature;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\IssueChangeLog;
use App\Models\LifeArea;
use App\Models\User;
use App\Queries\GetIssueBoardQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 課題のボードと状況（docs/product/screens/issues-proposal.md §7.6・§7.7）。
 */
class IssueBoardOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 09:00', 'Asia/Tokyo'));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function page(User $user, string $route, string $component, array $query = []): array
    {
        $props = [];
        $this->actingAs($user)->get(route($route, $query))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$props, $component): void {
                $page->component($component);
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function issue(User $user, string $key, array $attributes = []): Issue
    {
        return Issue::factory()->create(['user_id' => $user->id, 'issue_key' => $key, ...$attributes]);
    }

    public function test_guests_cannot_open_the_board_or_overview(): void
    {
        $this->get(route('issues.board'))->assertRedirect(route('login'));
        $this->get(route('issues.overview'))->assertRedirect(route('login'));
    }

    public function test_the_board_has_eight_status_columns_with_parents_and_children(): void
    {
        $user = User::factory()->create();
        $parent = $this->issue($user, 'CD-000001', ['status' => IssueStatus::Ongoing]);
        $this->issue($user, 'CD-000002', ['status' => IssueStatus::InProgress, 'parent_issue_id' => $parent->id]);
        $this->issue($user, 'CD-000003', ['status' => IssueStatus::InProgress, 'archived_at' => now()]);
        $this->issue(User::factory()->create(), 'CD-000004', ['status' => IssueStatus::InProgress]);

        $columns = $this->page($user, 'issues.board', 'Issues/Board')['columns'];

        $this->assertSame(array_column(IssueStatus::options(), 'value'), array_column($columns, 'status'));
        $inProgress = $columns[0];
        $this->assertSame([1, ['CD-000002']], [$inProgress['total'], array_column($inProgress['issues'], 'key')]);
        $this->assertSame('CD-000001', $inProgress['issues'][0]['parent']['key']);
        $this->assertSame(['CD-000001'], array_column(collect($columns)->firstWhere('status', 'ongoing')['issues'], 'key'));
    }

    public function test_a_status_filter_shows_only_those_columns_and_cards_are_capped(): void
    {
        $user = User::factory()->create();

        foreach (range(1, GetIssueBoardQuery::MAX_CARDS + 1) as $number) {
            $this->issue($user, sprintf('CD-%06d', $number), ['status' => IssueStatus::Idea]);
        }

        $columns = $this->page($user, 'issues.board', 'Issues/Board', ['status' => ['idea']])['columns'];

        $this->assertSame(['idea'], array_column($columns, 'status'));
        $this->assertSame(GetIssueBoardQuery::MAX_CARDS + 1, $columns[0]['total']);
        $this->assertCount(GetIssueBoardQuery::MAX_CARDS, $columns[0]['issues']);
    }

    public function test_the_status_changes_with_the_revision_and_is_recorded(): void
    {
        $user = User::factory()->create();
        $issue = $this->issue($user, 'CD-000001', ['status' => IssueStatus::NotStarted, 'title' => '資料を読む']);

        $this->actingAs($user)
            ->from(route('issues.board'))
            ->patch(route('issues.status.update', $issue), ['status' => 'in_progress', 'revision' => 1])
            ->assertRedirect(route('issues.board'))
            ->assertSessionHasNoErrors();

        $issue->refresh();
        $this->assertSame([IssueStatus::InProgress, 2, '資料を読む'], [$issue->status, $issue->revision, $issue->title]);
        $log = IssueChangeLog::query()->where('issue_id', $issue->id)->sole();
        $this->assertSame(['status' => ['from' => 'not_started', 'to' => 'in_progress']], $log->changes);
    }

    public function test_a_stale_revision_or_another_users_issue_is_not_changed(): void
    {
        $user = User::factory()->create();
        $issue = $this->issue($user, 'CD-000001', ['status' => IssueStatus::NotStarted, 'revision' => 3]);

        $this->actingAs($user)
            ->from(route('issues.board'))
            ->patch(route('issues.status.update', $issue), ['status' => 'completed', 'revision' => 2])
            ->assertSessionHasErrors('revision');
        $this->assertSame(IssueStatus::NotStarted, $issue->fresh()->status);

        $this->actingAs(User::factory()->create())
            ->patch(route('issues.status.update', $issue), ['status' => 'completed', 'revision' => 3])
            ->assertForbidden();
        $this->assertSame(IssueStatus::NotStarted, $issue->fresh()->status);

        $this->actingAs($user)
            ->patch(route('issues.status.update', $issue), ['status' => 'done', 'revision' => 3])
            ->assertSessionHasErrors('status');
    }

    public function test_the_overview_counts_by_status_category_and_due_with_the_scope(): void
    {
        $user = User::factory()->create();
        $area = LifeArea::factory()->create(['user_id' => $user->id, 'name' => '学習']);
        $parent = $this->issue($user, 'CD-000001', ['status' => IssueStatus::Ongoing, 'life_area_id' => $area->id]);
        $this->issue($user, 'CD-000002', ['status' => IssueStatus::Completed, 'parent_issue_id' => $parent->id, 'due_on' => '2026-12-01']);
        $this->issue($user, 'CD-000003', ['status' => IssueStatus::InProgress, 'parent_issue_id' => $parent->id, 'due_on' => '2026-12-09']);
        $this->issue($user, 'CD-000004', ['status' => IssueStatus::Idea]);
        $this->issue($user, 'CD-000005', ['status' => IssueStatus::Idea, 'archived_at' => now()]);

        $all = $this->page($user, 'issues.overview', 'Issues/Overview');

        $this->assertSame(4, $all['total']);
        $this->assertSame(
            ['in_progress' => 1, 'awaiting_review' => 0, 'completed' => 1, 'ongoing' => 1, 'idea' => 1, 'on_hold' => 0, 'not_started' => 0, 'unverified' => 0],
            array_column($all['byStatus'], 'count', 'status'),
        );
        $this->assertSame([['id' => $area->id, 'name' => '学習', 'count' => 1], ['id' => null, 'name' => '未分類', 'count' => 3]], $all['byLifeArea']);
        // 完了は期日を過ぎていても数えない。期日 12/9 は前日なので過ぎている。
        $this->assertSame([1, 2], [$all['overdue'], $all['noDue']]);
        $this->assertSame(['CD-000001'], array_column($all['parents'], 'key'));
        $this->assertSame(['completed' => 1, 'in_progress' => 1], $all['parents'][0]['childByStatus']);
        $this->assertSame(2, $all['parents'][0]['childTotal']);

        $this->assertSame(2, $this->page($user, 'issues.overview', 'Issues/Overview', ['scope' => 'parents'])['total']);
        $this->assertSame(2, $this->page($user, 'issues.overview', 'Issues/Overview', ['scope' => 'children'])['total']);
        $this->assertSame(1, $this->page($user, 'issues.overview', 'Issues/Overview', ['status' => ['idea'], 'archived' => 1])['total']);
    }

    public function test_the_overview_rejects_an_unknown_scope(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('issues.overview', ['scope' => 'everything']))
            ->assertSessionHasErrors('scope');
    }
}
