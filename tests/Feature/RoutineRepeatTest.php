<?php

namespace Tests\Feature;

use App\Enums\RoutinePlanStatus;
use App\Enums\RoutineRepeatOccurrenceStatus;
use App\Models\Routine;
use App\Models\RoutineItem;
use App\Models\RoutinePlan;
use App\Models\RoutineRepeatOccurrence;
use App\Models\RoutineRepeatRule;
use App\Models\RoutineSession;
use App\Models\RoutineStep;
use App\Models\User;
use App\Services\StartRoutineSessionService;
use Database\Seeders\MatrixRowSeeder;
use Database\Seeders\MetricSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 活動テンプレートの繰り返し設定（docs/product/screens/routines.md「繰り返し設定」）。
 */
class RoutineRepeatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MatrixRowSeeder::class);
        $this->seed(MetricSeeder::class);
        // 2026-12-14 は月曜日（利用者のタイムゾーンは既定の Asia/Tokyo）。
        $this->travelTo(Carbon::parse('2026-12-14 08:00', 'Asia/Tokyo'));
    }

    private function template(User $user, string $name = 'リハビリ（膝）'): Routine
    {
        $routine = Routine::factory()->create(['user_id' => $user->id, 'name' => $name]);
        RoutineStep::factory()->create([
            'routine_id' => $routine->id,
            'routine_item_id' => RoutineItem::factory()->create(['user_id' => $user->id])->id,
            'sort_order' => 1,
        ]);

        return $routine;
    }

    /**
     * @param  list<int>  $weekdays
     */
    private function repeat(Routine $routine, array $weekdays, string $startsOn = '2026-12-01', ?string $endsOn = null): RoutineRepeatRule
    {
        return RoutineRepeatRule::query()->create([
            'user_id' => $routine->user_id,
            'routine_id' => $routine->id,
            'weekdays' => $weekdays,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
        ]);
    }

    /**
     * @return list<string>
     */
    private function planTitlesOn(User $user, string $date): array
    {
        return RoutinePlan::query()->where('user_id', $user->id)->whereDate('scheduled_on', $date)->pluck('title')->all();
    }

    public function test_the_repeat_setting_is_saved_and_cleared(): void
    {
        $user = User::factory()->create();
        $routine = $this->template($user);

        $this->actingAs($user)->from(route('routines.show', $routine))
            ->put(route('routines.repeat.update', $routine), ['weekdays' => [5, 1, 3], 'starts_on' => '2026-12-14', 'ends_on' => null])
            ->assertRedirect(route('routines.show', $routine))
            ->assertSessionHasNoErrors();

        $rule = RoutineRepeatRule::query()->where('routine_id', $routine->id)->sole();
        $this->assertSame([1, 3, 5], $rule->weekdays);
        $this->assertSame('2026-12-14', $rule->starts_on->toDateString());

        $this->actingAs($user)->put(route('routines.repeat.update', $routine), ['weekdays' => []])->assertSessionHasNoErrors();
        $this->assertSame(0, RoutineRepeatRule::query()->count());
    }

    public function test_invalid_settings_and_other_users_templates_are_rejected(): void
    {
        $user = User::factory()->create();
        $routine = $this->template($user);

        $this->actingAs($user)->put(route('routines.repeat.update', $routine), ['weekdays' => [8], 'starts_on' => '2026-12-14'])
            ->assertSessionHasErrors('weekdays.0');
        $this->actingAs($user)->put(route('routines.repeat.update', $routine), ['weekdays' => [1], 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-01'])
            ->assertSessionHasErrors('ends_on');
        $this->actingAs($user)->put(route('routines.repeat.update', $routine), ['weekdays' => [1]])
            ->assertSessionHasErrors('starts_on');
        $this->actingAs(User::factory()->create())->put(route('routines.repeat.update', $routine), ['weekdays' => [1], 'starts_on' => '2026-12-14'])
            ->assertForbidden();

        $this->assertSame(0, RoutineRepeatRule::query()->count());
    }

    public function test_opening_today_creates_the_days_plans_once_from_the_template(): void
    {
        $user = User::factory()->create();
        $monday = $this->template($user);
        $this->repeat($monday, [1, 3, 5]);
        $this->repeat($this->template($user, '火曜だけ'), [2]);

        $this->actingAs($user)->get(route('routines.index'))->assertOk();
        $this->actingAs($user)->get(route('routines.index'))->assertOk();

        $this->assertSame(['リハビリ（膝）'], $this->planTitlesOn($user, '2026-12-14'));
        $plan = RoutinePlan::query()->where('user_id', $user->id)->sole();
        $this->assertSame([RoutinePlanStatus::Ready, $monday->id, 1], [$plan->status, $plan->routine_id, $plan->steps()->count()]);
        $this->assertSame(RoutineRepeatOccurrenceStatus::Active, RoutineRepeatOccurrence::query()->sole()->status);
    }

    public function test_past_and_future_days_are_not_created_when_viewed(): void
    {
        $user = User::factory()->create();
        $this->repeat($this->template($user), [1, 2, 3, 4, 5, 6, 7]);

        $this->actingAs($user)->get(route('routines.index', ['date' => '2026-12-15']))->assertOk();
        $this->actingAs($user)->get(route('routines.index', ['date' => '2026-12-13']))->assertOk();

        $this->assertSame(0, RoutinePlan::query()->count());
    }

    public function test_the_period_and_inactive_or_deleted_templates_are_respected(): void
    {
        $user = User::factory()->create();
        $this->repeat($this->template($user, '開始前'), [1], '2026-12-15');
        $this->repeat($this->template($user, '終了後'), [1], '2026-11-01', '2026-12-13');
        $this->repeat($this->template($user, '最終日'), [1], '2026-11-01', '2026-12-14');
        $inactive = $this->template($user, '使っていない');
        $inactive->update(['is_active' => false]);
        $this->repeat($inactive, [1]);
        $deleted = $this->template($user, '削除した');
        $this->repeat($deleted, [1]);
        $deleted->delete();

        $this->actingAs($user)->get(route('routines.index'))->assertOk();

        $this->assertSame(['最終日'], $this->planTitlesOn($user, '2026-12-14'));
    }

    public function test_a_plan_added_by_hand_is_used_and_a_deleted_plan_is_not_recreated(): void
    {
        $user = User::factory()->create();
        $routine = $this->template($user);
        $manual = RoutinePlan::factory()->create(['user_id' => $user->id, 'routine_id' => $routine->id, 'scheduled_on' => '2026-12-14', 'title' => '手で足した']);
        $this->repeat($routine, [1]);

        $this->actingAs($user)->get(route('routines.index'))->assertOk();
        $this->assertSame(['手で足した'], $this->planTitlesOn($user, '2026-12-14'));
        $this->assertSame($manual->id, RoutineRepeatOccurrence::query()->sole()->routine_plan_id);

        $manual->delete();
        $this->actingAs($user)->get(route('routines.index'))->assertOk();
        $this->assertSame([], $this->planTitlesOn($user, '2026-12-14'));
    }

    public function test_clearing_and_setting_again_on_the_same_day_does_not_duplicate(): void
    {
        $user = User::factory()->create();
        $routine = $this->template($user);
        $this->repeat($routine, [1]);
        $this->actingAs($user)->get(route('routines.index'));

        $this->actingAs($user)->put(route('routines.repeat.update', $routine), ['weekdays' => []]);
        $this->actingAs($user)->put(route('routines.repeat.update', $routine), ['weekdays' => [1], 'starts_on' => '2026-12-14']);
        $this->actingAs($user)->get(route('routines.index'));

        $this->assertCount(1, $this->planTitlesOn($user, '2026-12-14'));
    }

    public function test_skip_hides_the_plan_and_restore_brings_it_back(): void
    {
        $user = User::factory()->create();
        $this->repeat($this->template($user), [1]);
        $this->actingAs($user)->get(route('routines.index'));
        $occurrence = RoutineRepeatOccurrence::query()->sole();

        $this->actingAs($user)->post(route('routine-repeat-occurrences.skip', $occurrence))->assertSessionHasNoErrors();
        $this->assertSame(RoutineRepeatOccurrenceStatus::Skipped, $occurrence->fresh()->status);
        $this->assertSame(RoutinePlanStatus::Archived, $occurrence->plan->fresh()->status);

        // スキップした日は、開き直しても作り直さない。画面には繰り返しの印とスキップの状態を渡す。
        $this->actingAs($user)->get(route('routines.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('plans', 1)
                ->where('plans.0.status', 'archived')
                ->where('plans.0.repeat.status', 'skipped')
                ->where('plans.0.repeat.weekdays', [1]));

        $this->actingAs($user)->post(route('routine-repeat-occurrences.restore', $occurrence))->assertSessionHasNoErrors();
        $this->assertSame(RoutineRepeatOccurrenceStatus::Active, $occurrence->fresh()->status);
        $this->assertSame(RoutinePlanStatus::Ready, $occurrence->plan->fresh()->status);
    }

    public function test_a_started_plan_cannot_be_skipped_and_others_cannot_skip(): void
    {
        $user = User::factory()->create();
        $this->repeat($this->template($user), [1]);
        $this->actingAs($user)->get(route('routines.index'));
        $occurrence = RoutineRepeatOccurrence::query()->sole();

        $this->actingAs(User::factory()->create())->post(route('routine-repeat-occurrences.skip', $occurrence))->assertForbidden();

        RoutineSession::factory()->create(['user_id' => $user->id, 'routine_plan_id' => $occurrence->routine_plan_id]);
        $this->actingAs($user)->post(route('routine-repeat-occurrences.skip', $occurrence))->assertSessionHasErrors('occurrence');
        $this->assertSame(RoutineRepeatOccurrenceStatus::Active, $occurrence->fresh()->status);
    }

    public function test_templates_show_their_repeat_setting(): void
    {
        $user = User::factory()->create();
        $routine = $this->template($user);
        $this->repeat($routine, [1, 3, 5], '2026-12-14');
        $this->template($user, '繰り返しなし');

        $this->actingAs($user)->get(route('routines.index', ['tab' => 'routines']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('routines', fn ($routines) => collect($routines)->firstWhere('id', $routine->id)['repeat'] === ['weekdays' => [1, 3, 5], 'starts_on' => '2026-12-14', 'ends_on' => null]
                    && collect($routines)->firstWhere('name', '繰り返しなし')['repeat'] === null));

        $this->actingAs($user)->get(route('routines.show', $routine))
            ->assertInertia(fn (Assert $page) => $page->where('routine.repeat.weekdays', [1, 3, 5]));
    }

    public function test_a_skipped_plan_cannot_be_started_afterwards(): void
    {
        $user = User::factory()->create();
        $this->repeat($this->template($user), [1]);
        $this->actingAs($user)->get(route('routines.index'));
        $occurrence = RoutineRepeatOccurrence::query()->sole();
        $plan = $occurrence->plan;

        // 開始の権限を確かめたあと、セッションを作る前にスキップされた場合を再現する（サービスが状態を確かめ直す）。
        $this->actingAs($user)->post(route('routine-repeat-occurrences.skip', $occurrence))->assertSessionHasNoErrors();

        $this->expectException(ValidationException::class);
        app(StartRoutineSessionService::class)->handle($user, $plan);
    }
}
