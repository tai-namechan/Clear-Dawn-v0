<?php

namespace Tests\Feature;

use App\Enums\RoutineItemCategory;
use App\Enums\TrackingType;
use App\Models\Routine;
use App\Models\RoutineItem;
use App\Models\RoutineStep;
use App\Models\User;
use Database\Seeders\MatrixRowSeeder;
use Database\Seeders\MetricSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 活動テンプレートに種目をまとめて足す（docs/product/screens/routines.md「活動テンプレートの編集」）。
 */
class RoutineBulkStepsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MatrixRowSeeder::class);
        $this->seed(MetricSeeder::class);
    }

    private function item(User $user, string $name, TrackingType $tracking): RoutineItem
    {
        return RoutineItem::factory()->create([
            'user_id' => $user->id,
            'name' => $name,
            'tracking_type' => $tracking,
            'category' => RoutineItemCategory::Care,
            'default_amount_unit' => null,
            'default_load_unit' => null,
        ]);
    }

    public function test_items_are_added_in_order_with_previous_values_or_defaults(): void
    {
        $user = User::factory()->create();
        $routine = Routine::factory()->create(['user_id' => $user->id]);
        $used = $this->item($user, '膝の曲げ伸ばし', TrackingType::Reps);
        $other = Routine::factory()->create(['user_id' => $user->id]);
        RoutineStep::factory()->create([
            'routine_id' => $other->id, 'routine_item_id' => $used->id, 'sort_order' => 1,
            'target_blocks' => 2, 'target_amount' => 15, 'amount_unit' => '回', 'target_load' => null, 'load_unit' => null, 'rest_seconds' => 45, 'purpose' => 'care',
        ]);
        $duration = $this->item($user, '膝の裏のストレッチ', TrackingType::Duration);
        $weight = $this->item($user, 'スクワット', TrackingType::WeightReps);
        RoutineStep::factory()->create(['routine_id' => $routine->id, 'routine_item_id' => $weight->id, 'sort_order' => 1]);

        $this->actingAs($user)
            ->postJson(route('routine-steps.bulk-store', $routine), ['routine_item_ids' => [$duration->id, $used->id]])
            ->assertOk()
            ->assertJsonCount(2, 'steps');

        $steps = $routine->routineSteps()->get();
        $this->assertSame([$weight->id, $duration->id, $used->id], $steps->pluck('routine_item_id')->all());
        $this->assertSame([2, 3], [$steps[1]->sort_order, $steps[2]->sort_order]);
        // 使ったことがない時間の種目は既定（2 セット × 30 秒）、使ったことがある種目は前の値。
        $this->assertEquals([2, 30, '秒', null], [$steps[1]->target_blocks, $steps[1]->target_amount, $steps[1]->amount_unit, $steps[1]->rest_seconds]);
        $this->assertEquals([2, 15, '回', 45, 'care'], [$steps[2]->target_blocks, $steps[2]->target_amount, $steps[2]->amount_unit, $steps[2]->rest_seconds, $steps[2]->purpose?->value]);
    }

    public function test_default_amounts_are_expressed_in_the_items_own_unit(): void
    {
        $user = User::factory()->create();
        $routine = Routine::factory()->create(['user_id' => $user->id]);
        $minutes = $this->item($user, '身体＋調弦', TrackingType::Duration);
        $minutes->update(['default_amount_unit' => '分']);
        $meters = $this->item($user, 'ウォーキング', TrackingType::Distance);
        $meters->update(['default_amount_unit' => 'm']);
        $pages = $this->item($user, '単語帳', TrackingType::Count);
        $pages->update(['default_amount_unit' => 'ページ']);
        $mismatched = $this->item($user, '素振り', TrackingType::Duration);
        $mismatched->update(['default_amount_unit' => 'km']);

        $this->actingAs($user)
            ->postJson(route('routine-steps.bulk-store', $routine), ['routine_item_ids' => [$minutes->id, $meters->id, $pages->id, $mismatched->id]])
            ->assertOk();

        $steps = $routine->routineSteps()->get();
        // 30 秒は 0.5 分、1 km は 1000 m。単位だけを差し替えて量が変わることはない。
        $this->assertEquals([0.5, '分'], [$steps[0]->target_amount, $steps[0]->amount_unit]);
        $this->assertEquals([1000, 'm'], [$steps[1]->target_amount, $steps[1]->amount_unit]);
        $this->assertEquals([10, 'ページ'], [$steps[2]->target_amount, $steps[2]->amount_unit]);
        // 時間の種目に距離の単位が付いているような換算できない組み合わせは、既定の単位のまま。
        $this->assertEquals([30, '秒'], [$steps[3]->target_amount, $steps[3]->amount_unit]);
    }

    public function test_other_users_items_and_templates_are_rejected(): void
    {
        $user = User::factory()->create();
        $routine = Routine::factory()->create(['user_id' => $user->id]);
        $foreignItem = $this->item(User::factory()->create(), '他人の種目', TrackingType::Reps);

        $this->actingAs($user)->postJson(route('routine-steps.bulk-store', $routine), ['routine_item_ids' => [$foreignItem->id]])
            ->assertJsonValidationErrors('routine_item_ids.0');
        // 他人が自分の種目を、こちらのテンプレートに足そうとしても断る。
        $this->actingAs(User::query()->findOrFail($foreignItem->user_id))->postJson(route('routine-steps.bulk-store', $routine), ['routine_item_ids' => [$foreignItem->id]])
            ->assertStatus(403);
        $this->actingAs($user)->postJson(route('routine-steps.bulk-store', $routine), ['routine_item_ids' => []])
            ->assertJsonValidationErrors('routine_item_ids');

        $this->assertSame(0, RoutineStep::query()->count());
    }

    public function test_the_editor_receives_the_values_each_item_would_be_added_with(): void
    {
        $user = User::factory()->create();
        $routine = Routine::factory()->create(['user_id' => $user->id]);
        $reps = $this->item($user, 'タオルギャザー', TrackingType::Reps);
        $check = $this->item($user, 'アイシング', TrackingType::Check);

        $this->actingAs($user)->get(route('routines.show', $routine))
            ->assertInertia(fn (Assert $page) => $page
                ->where("itemDefaults.{$reps->id}.from", 'default')
                ->where("itemDefaults.{$reps->id}.target_blocks", 3)
                ->where("itemDefaults.{$reps->id}.rest_seconds", 60)
                ->where("itemDefaults.{$check->id}.target_amount", null));
    }
}
