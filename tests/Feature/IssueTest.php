<?php

namespace Tests\Feature;

use App\Enums\IssueStatus;
use App\Models\Goal;
use App\Models\Issue;
use App\Models\IssueChangeLog;
use App\Models\IssueComment;
use App\Models\LifeArea;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 課題管理の基礎（ADR-0014 Stage 3、docs/product/screens/issues-proposal.md）。
 */
class IssueTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'title' => '音階練習の計画を確認',
            'status' => 'not_started',
            ...$overrides,
        ];
    }

    private function createIssue(User $user, array $overrides = []): Issue
    {
        $this->actingAs($user)->post(route('issues.store'), $this->payload($overrides))->assertSessionHasNoErrors();

        return Issue::query()->where('user_id', $user->id)->latest('issue_key')->firstOrFail();
    }

    public function test_guests_cannot_use_issues(): void
    {
        $this->get(route('issues.index'))->assertRedirect(route('login'));
        $this->post(route('issues.store'), $this->payload())->assertRedirect(route('login'));
    }

    public function test_an_issue_is_created_with_a_sequential_key_and_unset_values_stay_null(): void
    {
        $user = User::factory()->create();

        $first = $this->createIssue($user);
        $second = $this->createIssue($user, ['title' => '投球計測の調査', 'status' => 'idea']);

        $this->assertSame('CD-000001', $first->issue_key);
        $this->assertSame('CD-000002', $second->issue_key);
        $this->assertSame(IssueStatus::NotStarted, $first->status);
        $this->assertNull($first->due_on);
        $this->assertNull($first->priority);
        $this->assertNull($first->estimate_minutes);
        $this->assertSame(1, $first->revision);
        $this->assertSame(IssueChangeLog::ACTION_CREATED, $first->changeLogs()->sole()->action);

        // 0 分は未指定（NULL）と区別して保存する。
        $zero = $this->createIssue($user, ['estimate_minutes' => 0]);
        $this->assertSame(0, $zero->estimate_minutes);
    }

    public function test_keys_are_numbered_per_user(): void
    {
        $this->createIssue(User::factory()->create());

        $this->assertSame('CD-000001', $this->createIssue(User::factory()->create())->issue_key);
    }

    public function test_title_and_an_explicit_status_are_required(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('issues.store'), ['title' => '', 'status' => 'done'])
            ->assertSessionHasErrors(['title', 'status']);
        $this->actingAs($user)
            ->post(route('issues.store'), ['title' => '状態なし'])
            ->assertSessionHasErrors(['status' => '状態を選んでください。']);
        $this->actingAs($user)
            ->post(route('issues.store'), $this->payload(['starts_on' => '2026-12-10', 'due_on' => '2026-12-01']))
            ->assertSessionHasErrors(['due_on' => '期日は開始日以降にしてください。']);

        $this->assertSame(0, Issue::query()->count());
    }

    public function test_only_the_owner_can_see_or_change_an_issue(): void
    {
        $owner = User::factory()->create();
        $issue = $this->createIssue($owner);
        $other = User::factory()->create();

        $this->actingAs($other)->get(route('issues.show', $issue))->assertForbidden();
        $this->actingAs($other)->patch(route('issues.update', $issue), $this->payload(['revision' => 1]))->assertForbidden();
        $this->actingAs($other)->post(route('issues.archive', $issue), ['revision' => 1])->assertForbidden();
        $this->actingAs($other)->post(route('issues.comments.store', $issue), ['body' => 'のぞき'])->assertForbidden();

        $this->assertSame('音階練習の計画を確認', $issue->fresh()->title);
        $this->assertSame(0, $issue->comments()->count());
    }

    public function test_other_users_parents_categories_and_goals_cannot_be_used(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $othersIssue = Issue::factory()->create(['user_id' => $other->id]);
        $othersArea = LifeArea::factory()->create(['user_id' => $other->id]);
        $othersGoal = Goal::factory()->create(['user_id' => $other->id]);

        $this->actingAs($user)
            ->post(route('issues.store'), $this->payload([
                'parent_issue_id' => $othersIssue->id,
                'life_area_id' => $othersArea->id,
                'goal_id' => $othersGoal->id,
            ]))
            ->assertSessionHasErrors(['parent_issue_id', 'life_area_id', 'goal_id']);
    }

    public function test_parent_and_child_are_limited_to_two_levels(): void
    {
        $user = User::factory()->create();
        $parent = $this->createIssue($user, ['title' => '音楽の基礎を身につける', 'status' => 'ongoing']);
        $child = $this->createIssue($user, ['parent_issue_id' => $parent->id]);

        // 子の下に孫は作れない。
        $this->actingAs($user)
            ->post(route('issues.store'), $this->payload(['parent_issue_id' => $child->id]))
            ->assertSessionHasErrors(['parent_issue_id' => '子の課題の下には、さらに子を作れません（親子は 2 階層までです）。']);

        // 子を持つ課題は、ほかの課題の子にできない。
        $other = $this->createIssue($user, ['title' => '別の親']);
        $this->actingAs($user)
            ->patch(route('issues.update', $parent), $this->payload(['revision' => 1, 'parent_issue_id' => $other->id, 'status' => 'ongoing']))
            ->assertSessionHasErrors(['parent_issue_id']);

        // 自分自身は親にできない。
        $this->actingAs($user)
            ->patch(route('issues.update', $other), $this->payload(['revision' => 1, 'parent_issue_id' => $other->id]))
            ->assertSessionHasErrors(['parent_issue_id' => '自分自身を親にはできません。']);

        $this->assertNull($parent->fresh()->parent_issue_id);
    }

    public function test_editing_records_only_changed_fields_and_advances_the_revision(): void
    {
        $user = User::factory()->create();
        $area = LifeArea::factory()->create(['user_id' => $user->id, 'name' => 'バイオリン']);
        $issue = $this->createIssue($user);

        $this->actingAs($user)
            ->patch(route('issues.update', $issue), $this->payload([
                'revision' => 1,
                'status' => 'in_progress',
                'life_area_id' => $area->id,
                'due_on' => '2026-12-31',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('issues.show', $issue));

        $issue->refresh();
        $this->assertSame(2, $issue->revision);
        $log = $issue->changeLogs()->where('action', IssueChangeLog::ACTION_UPDATED)->sole();
        $this->assertSame(['status', 'life_area_id', 'due_on'], array_keys($log->changes));
        $this->assertSame(['from' => 'not_started', 'to' => 'in_progress'], $log->changes['status']);

        $this->actingAs($user)->get(route('issues.show', $issue))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Issues/Show')
                ->where('issue.history.0.actionLabel', '編集')
                ->where('issue.history.0.changes.0', ['field' => '状態', 'from' => '未着手', 'to' => '進行中'])
                ->where('issue.history.0.changes.1', ['field' => 'カテゴリー', 'from' => null, 'to' => 'バイオリン']),
            );

        // 何も変えない保存は履歴を増やさず revision も進めない。
        $this->actingAs($user)->patch(route('issues.update', $issue), $this->payload([
            'revision' => 2, 'status' => 'in_progress', 'life_area_id' => $area->id, 'due_on' => '2026-12-31',
        ]));
        $this->assertSame(2, $issue->fresh()->revision);
    }

    public function test_a_stale_revision_does_not_overwrite_newer_changes(): void
    {
        $user = User::factory()->create();
        $issue = $this->createIssue($user);
        $this->actingAs($user)->patch(route('issues.update', $issue), $this->payload(['revision' => 1, 'title' => '新しい題']));

        $this->actingAs($user)
            ->patch(route('issues.update', $issue), $this->payload(['revision' => 1, 'title' => '古い画面から']))
            ->assertSessionHasErrors(['revision']);

        $this->assertSame('新しい題', $issue->fresh()->title);
    }

    public function test_archiving_keeps_children_and_can_be_undone(): void
    {
        $user = User::factory()->create();
        $parent = $this->createIssue($user);
        $child = $this->createIssue($user, ['parent_issue_id' => $parent->id]);

        $this->actingAs($user)->post(route('issues.archive', $parent), ['revision' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($parent->fresh()->isArchived());
        $this->assertFalse($child->fresh()->isArchived());

        $this->actingAs($user)->post(route('issues.restore', $parent), ['revision' => 2])->assertSessionHasNoErrors();
        $this->assertFalse($parent->fresh()->isArchived());
        $this->assertSame(
            [IssueChangeLog::ACTION_RESTORED, IssueChangeLog::ACTION_ARCHIVED, IssueChangeLog::ACTION_CREATED],
            $parent->changeLogs()->pluck('action')->all(),
        );
    }

    public function test_comments_can_be_added_corrected_and_deleted_with_history(): void
    {
        $user = User::factory()->create();
        $issue = $this->createIssue($user);

        $this->actingAs($user)->post(route('issues.comments.store', $issue), ['body' => '先生に確認する'])->assertSessionHasNoErrors();
        $comment = $issue->comments()->sole();

        $this->actingAs($user)->patch(route('issues.comments.update', [$issue, $comment]), ['body' => '先生に来週確認する', 'revision' => 1])
            ->assertSessionHasNoErrors();
        $this->actingAs($user)->patch(route('issues.comments.update', [$issue, $comment]), ['body' => '古い画面から', 'revision' => 1])
            ->assertSessionHasErrors(['comment']);
        $this->actingAs($user)->delete(route('issues.comments.destroy', [$issue, $comment]), ['revision' => 2])
            ->assertSessionHasNoErrors();

        $comment->refresh();
        $this->assertNotNull($comment->deleted_at);
        $this->assertSame('先生に来週確認する', $comment->body);
        $this->assertSame(1, $issue->fresh()->revision);

        $this->actingAs($user)->get(route('issues.show', $issue))
            ->assertInertia(fn (Assert $page) => $page
                ->where('issue.comments.0.deleted', true)
                ->where('issue.comments.0.body', null)
                ->where('issue.history.0.actionLabel', 'コメントの削除')
                ->where('issue.history.1.changes.0', ['field' => 'コメント', 'from' => '先生に確認する', 'to' => '先生に来週確認する']),
            );
    }

    public function test_a_comment_is_only_reachable_through_its_own_issue(): void
    {
        $user = User::factory()->create();
        $issue = $this->createIssue($user);
        $another = $this->createIssue($user);
        $comment = IssueComment::factory()->create(['issue_id' => $another->id]);

        $this->actingAs($user)
            ->patch(route('issues.comments.update', [$issue, $comment]), ['body' => 'ずらす', 'revision' => 1])
            ->assertNotFound();
    }

    public function test_the_list_groups_children_under_parents_and_hides_archived_issues(): void
    {
        $user = User::factory()->create();
        $parent = Issue::factory()->create(['user_id' => $user->id, 'issue_key' => 'CD-000001', 'title' => '音楽の基礎', 'status' => IssueStatus::Ongoing]);
        Issue::factory()->childOf($parent)->create(['issue_key' => 'CD-000002', 'title' => '音階', 'status' => IssueStatus::AwaitingReview]);
        Issue::factory()->childOf($parent)->create(['issue_key' => 'CD-000003', 'title' => 'ボウイング', 'status' => IssueStatus::NotStarted]);
        Issue::factory()->create(['user_id' => $user->id, 'issue_key' => 'CD-000004', 'title' => '投球計測', 'status' => IssueStatus::Idea]);
        Issue::factory()->archived()->create(['user_id' => $user->id, 'issue_key' => 'CD-000005', 'title' => '古い課題']);
        Issue::factory()->create(['issue_key' => 'CD-000001', 'title' => 'ほかの人の課題']);

        $this->actingAs($user)->get(route('issues.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Issues/Index')
                ->where('pagination.total', 2)
                ->where('issues.0.key', 'CD-000001')
                ->where('issues.0.childCount', 2)
                ->where('issues.0.children.0.key', 'CD-000002')
                ->where('issues.1.key', 'CD-000004'),
            );

        // 子だけが条件に合うときは、親を文脈として出す（matched = false）。
        $this->actingAs($user)->get(route('issues.index', ['status' => ['awaiting_review']]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pagination.total', 1)
                ->where('issues.0.key', 'CD-000001')
                ->where('issues.0.matched', false)
                ->has('issues.0.children', 1)
                ->where('issues.0.children.0.key', 'CD-000002'),
            );

        $this->actingAs($user)->get(route('issues.index', ['q' => '投球']))
            ->assertInertia(fn (Assert $page) => $page->where('pagination.total', 1)->where('issues.0.matched', true));

        $this->actingAs($user)->get(route('issues.index', ['archived' => 1]))
            ->assertInertia(fn (Assert $page) => $page->where('pagination.total', 1)->where('issues.0.key', 'CD-000005'));
    }

    public function test_due_filters_separate_unset_and_overdue(): void
    {
        Carbon::setTestNow('2026-12-11 12:00:00');
        $user = User::factory()->create(['timezone' => 'Asia/Tokyo']);
        Issue::factory()->create(['user_id' => $user->id, 'issue_key' => 'CD-000001', 'due_on' => '2026-12-10']);
        Issue::factory()->create(['user_id' => $user->id, 'issue_key' => 'CD-000002', 'due_on' => '2026-12-11']);
        Issue::factory()->create(['user_id' => $user->id, 'issue_key' => 'CD-000003', 'due_on' => '2026-12-01', 'status' => IssueStatus::Completed]);
        Issue::factory()->create(['user_id' => $user->id, 'issue_key' => 'CD-000004']);

        // 期日当日は超過ではない。完了も除く。
        $this->actingAs($user)->get(route('issues.index', ['due' => 'overdue']))
            ->assertInertia(fn (Assert $page) => $page->where('pagination.total', 1)->where('issues.0.key', 'CD-000001'));
        $this->actingAs($user)->get(route('issues.index', ['due' => 'none']))
            ->assertInertia(fn (Assert $page) => $page->where('pagination.total', 1)->where('issues.0.key', 'CD-000004'));
    }

    public function test_the_list_is_paginated_by_top_level_issues(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 31) as $number) {
            Issue::factory()->create(['user_id' => $user->id, 'issue_key' => sprintf('CD-%06d', $number)]);
        }

        $this->actingAs($user)->get(route('issues.index', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pagination.total', 31)
                ->where('pagination.lastPage', 2)
                ->has('issues', 1)
                ->where('issues.0.key', 'CD-000031'),
            );
    }

    public function test_a_link_to_a_goal_deleted_later_can_stay_when_editing_other_fields(): void
    {
        $user = User::factory()->create();
        $goal = Goal::factory()->create(['user_id' => $user->id, 'name' => '球速アップ']);
        $deletedElsewhere = Goal::factory()->create(['user_id' => $user->id]);
        $issue = $this->createIssue($user, ['goal_id' => $goal->id]);
        $goal->delete();
        $deletedElsewhere->delete();

        $this->actingAs($user)->get(route('issues.show', $issue))
            ->assertInertia(fn (Assert $page) => $page->where('options.goals', [['id' => $goal->id, 'name' => '球速アップ（削除済み）']]));

        // いまの目標を付けたままタイトルだけ変えられる。
        $this->actingAs($user)
            ->patch(route('issues.update', $issue), $this->payload(['revision' => 1, 'title' => '題を変える', 'goal_id' => $goal->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame($goal->id, $issue->fresh()->goal_id);

        // 削除済みの別の目標を新しく選ぶことはできない。
        $this->actingAs($user)
            ->patch(route('issues.update', $issue), $this->payload(['revision' => 2, 'goal_id' => $deletedElsewhere->id]))
            ->assertSessionHasErrors(['goal_id']);
    }
}
