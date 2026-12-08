<?php

namespace Tests\Feature\Yoyu;

use App\Domain\Kioku\Jobs\EnrichMemoryJob;
use App\Domain\Kioku\Models\Memory;
use App\Domain\Yoyu\Models\YoyuFocusItem;
use App\Domain\Yoyu\Models\YoyuTask;
use App\Domain\Yoyu\Services\ConvertFocusItemToTaskService;
use App\Domain\Yoyu\Services\YoyuTaskListQuery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ヨユウ「頭の中」とタスク一覧の約束（STR-01 / STR-09）。
 */
class YoyuFocusAndTaskRulesTest extends TestCase
{
    use RefreshDatabase;

    private function focusFor(User $user, string $raw = '牛乳を買う'): YoyuFocusItem
    {
        $memory = Memory::factory()->create(['user_id' => $user->id, 'raw_content' => $raw]);

        return YoyuFocusItem::factory()->create(['user_id' => $user->id, 'memory_id' => $memory->id]);
    }

    private function convert(User $user, YoyuFocusItem $focus): TestResponse
    {
        return $this->actingAs($user)->patch(route('yoyu.focus.update', $focus), [
            'status' => 'tasked',
            'convert_to_task' => true,
        ]);
    }

    public function test_converting_the_same_item_twice_creates_only_one_task(): void
    {
        $user = User::factory()->create();
        $focus = $this->focusFor($user);

        $this->convert($user, $focus)->assertRedirect();
        $this->convert($user, $focus)->assertRedirect();

        $this->assertSame(1, YoyuTask::query()->withoutUserScope()->where('user_id', $user->id)->count());
        $focus->refresh();
        $this->assertSame('tasked', $focus->status);
        $this->assertSame('牛乳を買う', YoyuTask::query()->withoutUserScope()->findOrFail($focus->converted_task_id)->title);
    }

    public function test_service_returns_the_existing_task_on_the_second_call(): void
    {
        $user = User::factory()->create();
        $focus = $this->focusFor($user);
        $service = app(ConvertFocusItemToTaskService::class);

        $first = $service->convert($focus);
        $second = $service->convert($focus->fresh());

        $this->assertTrue($first['created']);
        $this->assertFalse($second['created']);
        $this->assertSame($first['task']->id, $second['task']->id);
    }

    public function test_a_deleted_task_is_created_again_on_conversion(): void
    {
        $user = User::factory()->create();
        $focus = $this->focusFor($user);
        $service = app(ConvertFocusItemToTaskService::class);

        $first = $service->convert($focus)['task'];
        $first->delete();
        $again = $service->convert($focus->fresh());

        $this->assertTrue($again['created']);
        $this->assertNotSame($first->id, $again['task']->id);
    }

    public function test_task_title_is_cut_to_the_maximum_length(): void
    {
        $user = User::factory()->create();
        $focus = $this->focusFor($user, str_repeat('あ', ConvertFocusItemToTaskService::TITLE_MAX_LENGTH + 10));

        $task = app(ConvertFocusItemToTaskService::class)->convert($focus)['task'];

        $this->assertSame(ConvertFocusItemToTaskService::TITLE_MAX_LENGTH, mb_strlen($task->title));
    }

    public function test_another_users_item_cannot_be_converted(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $focus = $this->focusFor($owner);

        $this->convert($intruder, $focus)->assertNotFound();

        $this->assertSame(0, YoyuTask::query()->withoutUserScope()->count());
    }

    public function test_mind_dump_goes_through_the_shared_kioku_capture_path(): void
    {
        Bus::fake([EnrichMemoryJob::class]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('yoyu.focus.store'), ['text' => '週末に部屋を片付ける'])->assertRedirect();

        $memory = Memory::query()->withoutUserScope()->where('user_id', $user->id)->sole();
        $this->assertSame('yoyu', $memory->source_type);
        $this->assertSame('text', $memory->raw_kind?->value ?? $memory->raw_kind);
        $this->assertSame(1, YoyuFocusItem::query()->withoutUserScope()->where('memory_id', $memory->id)->count());
        Bus::assertDispatchedTimes(EnrichMemoryJob::class, 1);
    }

    public function test_tasks_tab_caps_open_and_done_tasks_and_hides_cancelled(): void
    {
        $user = User::factory()->create();
        YoyuTask::factory()->count(YoyuTaskListQuery::OPEN_LIMIT + 3)->create(['user_id' => $user->id, 'status' => 'planned']);
        YoyuTask::factory()->count(YoyuTaskListQuery::DONE_LIMIT + 2)->create(['user_id' => $user->id, 'status' => 'done']);
        YoyuTask::factory()->create(['user_id' => $user->id, 'status' => 'cancelled']);
        YoyuTask::factory()->create(['status' => 'planned']);

        $tasks = collect(app(YoyuTaskListQuery::class)->forTasksTab($user));

        $this->assertSame(YoyuTaskListQuery::OPEN_LIMIT, $tasks->where('status', 'planned')->count());
        $this->assertSame(YoyuTaskListQuery::DONE_LIMIT, $tasks->where('status', 'done')->count());
        $this->assertSame(0, $tasks->where('status', 'cancelled')->count());
    }

    public function test_chat_context_only_uses_the_newest_open_tasks(): void
    {
        $user = User::factory()->create();
        YoyuTask::factory()->count(YoyuTaskListQuery::CHAT_CONTEXT_LIMIT + 5)->create(['user_id' => $user->id, 'status' => 'doing']);
        YoyuTask::factory()->create(['user_id' => $user->id, 'status' => 'done']);

        $tasks = app(YoyuTaskListQuery::class)->openForChat($user);

        $this->assertCount(YoyuTaskListQuery::CHAT_CONTEXT_LIMIT, $tasks);
        $this->assertTrue($tasks->every(fn (YoyuTask $task): bool => $task->status === 'doing'));
    }

    public function test_new_task_without_status_or_estimate_uses_the_model_defaults(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('yoyu.tasks.store'), ['title' => '請求書を出す'])->assertRedirect();

        $task = YoyuTask::query()->withoutUserScope()->where('user_id', $user->id)->sole();
        $this->assertSame('planned', $task->status);
        $this->assertSame(YoyuTask::DEFAULT_ESTIMATE_MINUTES, $task->estimate_minutes);
    }

    public function test_unknown_task_status_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('yoyu.tasks.store'), ['title' => 'x', 'status' => 'archived'])
            ->assertSessionHasErrors('status');
    }
}
