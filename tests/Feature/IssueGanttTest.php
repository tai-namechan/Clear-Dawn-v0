<?php

namespace Tests\Feature;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\LifeArea;
use App\Models\User;
use App\Queries\GetIssueGanttQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 課題のガント（docs/product/screens/issues-proposal.md §7.5）。
 */
class IssueGanttTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 2026-12-10（木）。週の表示は 12/7（月）〜 2027/1/3 の 4 週。
        $this->travelTo(Carbon::parse('2026-12-10 09:00', 'Asia/Tokyo'));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function gantt(User $user, array $query = []): array
    {
        $props = [];
        $this->actingAs($user)->get(route('issues.gantt', $query))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $page->component('Issues/Gantt');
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

    /**
     * @param  array<string, mixed>  $props
     * @return list<string>
     */
    private function rowKeys(array $props): array
    {
        return array_column($props['rows'], 'key');
    }

    public function test_guests_cannot_open_the_gantt(): void
    {
        $this->get(route('issues.gantt'))->assertRedirect(route('login'));
    }

    public function test_the_default_period_is_four_weeks_from_this_weeks_monday(): void
    {
        $props = $this->gantt(User::factory()->create());

        $this->assertSame([
            'view' => 'week',
            'start' => '2026-12-07',
            'end' => '2027-01-03',
            'previous' => '2026-11-30',
            'next' => '2026-12-14',
            'today' => '2026-12-10',
        ], $props['period']);
    }

    public function test_the_month_view_covers_six_months_from_the_first_day(): void
    {
        $props = $this->gantt(User::factory()->create(), ['view' => 'month', 'start' => '2027-01-31']);

        $this->assertSame(['month', '2027-01-01', '2027-06-30', '2026-12-01', '2027-02-01'], [
            $props['period']['view'], $props['period']['start'], $props['period']['end'], $props['period']['previous'], $props['period']['next'],
        ]);
    }

    public function test_only_issues_overlapping_the_period_are_shown_by_their_dates(): void
    {
        $user = User::factory()->create();
        $this->issue($user, 'CD-000001', ['starts_on' => '2026-11-20', 'due_on' => '2026-12-07']); // 最初の日に重なる
        $this->issue($user, 'CD-000002', ['starts_on' => '2027-01-03', 'due_on' => '2027-02-01']); // 最後の日に重なる
        $this->issue($user, 'CD-000003', ['starts_on' => '2026-11-01', 'due_on' => '2026-12-06']); // 前に外れる
        $this->issue($user, 'CD-000004', ['starts_on' => '2026-12-15']); // 開始日だけ・中
        $this->issue($user, 'CD-000005', ['due_on' => '2027-01-04']); // 期日だけ・外
        $this->issue($user, 'CD-000006'); // 日付なし
        $this->issue(User::factory()->create(), 'CD-000007', ['starts_on' => '2026-12-08', 'due_on' => '2026-12-09']); // ほかの利用者

        $props = $this->gantt($user);

        $this->assertSame(['CD-000001', 'CD-000002', 'CD-000004'], $this->rowKeys($props));
        $this->assertSame(['CD-000006'], array_column($props['undated'], 'key'));
        $this->assertSame([3, 1], [$props['parentTotal'], $props['undatedTotal']]);
    }

    public function test_a_parent_is_shown_dimmed_for_children_in_the_period_without_computing_its_dates(): void
    {
        $user = User::factory()->create();
        $parent = $this->issue($user, 'CD-000001');
        $this->issue($user, 'CD-000002', ['parent_issue_id' => $parent->id, 'starts_on' => '2026-12-08', 'due_on' => '2026-12-12']);
        $this->issue($user, 'CD-000003', ['parent_issue_id' => $parent->id, 'due_on' => '2027-03-01']);

        $props = $this->gantt($user);

        $this->assertSame(['CD-000001'], $this->rowKeys($props));
        $row = $props['rows'][0];
        $this->assertFalse($row['matched']);
        $this->assertNull($row['startsOn']);
        $this->assertNull($row['dueOn']);
        $this->assertSame(['CD-000002'], array_column($row['children'], 'key'));
        $this->assertNull($parent->fresh()->starts_on);
        // 日付のない親も「日付未指定」に入る。
        $this->assertSame(['CD-000001'], array_column($props['undated'], 'key'));
    }

    public function test_the_list_filters_apply_to_the_gantt(): void
    {
        $user = User::factory()->create();
        $this->issue($user, 'CD-000001', ['title' => '通信経路を図にする', 'status' => IssueStatus::InProgress, 'due_on' => '2026-12-20']);
        $this->issue($user, 'CD-000002', ['title' => '音階', 'status' => IssueStatus::Idea, 'due_on' => '2026-12-21']);
        $this->issue($user, 'CD-000003', ['title' => '通信の資料', 'status' => IssueStatus::Idea, 'due_on' => '2026-12-22', 'archived_at' => now()]);

        $this->assertSame(['CD-000001'], $this->rowKeys($this->gantt($user, ['status' => ['in_progress']])));
        $this->assertSame(['CD-000001'], $this->rowKeys($this->gantt($user, ['q' => '通信'])));
        $this->assertSame(['CD-000003'], $this->rowKeys($this->gantt($user, ['archived' => 1])));
    }

    public function test_too_many_parents_are_capped_with_the_total_count(): void
    {
        $user = User::factory()->create();

        foreach (range(1, GetIssueGanttQuery::MAX_PARENTS + 2) as $number) {
            $this->issue($user, sprintf('CD-%06d', $number), ['due_on' => '2026-12-20']);
        }

        $props = $this->gantt($user);

        $this->assertCount(GetIssueGanttQuery::MAX_PARENTS, $props['rows']);
        $this->assertSame(GetIssueGanttQuery::MAX_PARENTS + 2, $props['parentTotal']);
    }

    public function test_invalid_period_parameters_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('issues.gantt', ['view' => 'year', 'start' => '2026-13-01']))
            ->assertSessionHasErrors(['view', 'start']);
    }

    public function test_children_are_capped_per_parent_with_the_count_in_the_period(): void
    {
        $user = User::factory()->create();
        $parent = $this->issue($user, 'CD-000001');

        foreach (range(2, GetIssueGanttQuery::MAX_CHILDREN_PER_PARENT + 3) as $number) {
            $this->issue($user, sprintf('CD-%06d', $number), ['parent_issue_id' => $parent->id, 'due_on' => '2026-12-20']);
        }
        $this->issue($user, 'CD-000099', ['parent_issue_id' => $parent->id, 'due_on' => '2027-03-01']); // 期間の外

        $row = $this->gantt($user)['rows'][0];

        $this->assertCount(GetIssueGanttQuery::MAX_CHILDREN_PER_PARENT, $row['children']);
        $this->assertSame(GetIssueGanttQuery::MAX_CHILDREN_PER_PARENT + 2, $row['childrenInPeriod']);
        $this->assertSame('CD-000002', $row['children'][0]['key']);
    }

    public function test_the_undated_list_loads_categories_and_goals_without_a_query_per_row(): void
    {
        $user = User::factory()->create();
        $area = LifeArea::factory()->create(['user_id' => $user->id]);

        foreach (range(1, 10) as $number) {
            $this->issue($user, sprintf('CD-%06d', $number), ['life_area_id' => $area->id]);
        }

        DB::enableQueryLog();
        $props = $this->gantt($user);
        $lifeAreaQueries = collect(DB::getQueryLog())
            ->filter(fn (array $entry): bool => str_contains($entry['query'], 'from "life_areas"'))
            ->count();

        $this->assertSame($area->name, $props['undated'][0]['lifeArea']['name']);
        $this->assertLessThanOrEqual(2, $lifeAreaQueries);
    }
}
