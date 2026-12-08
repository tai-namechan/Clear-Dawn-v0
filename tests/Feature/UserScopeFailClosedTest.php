<?php

namespace Tests\Feature;

use App\Domain\Yoyu\Models\YoyuTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * キオク・ヨユウの全体スコープ（BelongsToUser）の約束（監査 H-4）。
 */
class UserScopeFailClosedTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_user_only_sees_their_own_rows(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $mine = YoyuTask::factory()->create(['user_id' => $me->id]);
        YoyuTask::factory()->create(['user_id' => $other->id]);

        $this->actingAs($me);

        $this->assertSame([$mine->id], YoyuTask::query()->pluck('id')->all());
    }

    /**
     * ジョブ・コマンドのようにログインしていない実行では、誰のデータも返さない。
     */
    public function test_queries_without_a_signed_in_user_return_nothing(): void
    {
        YoyuTask::factory()->count(2)->create();
        Auth::logout();

        $this->assertSame(0, YoyuTask::query()->count());
    }

    public function test_jobs_can_opt_out_explicitly_with_a_user_condition(): void
    {
        $owner = User::factory()->create();
        YoyuTask::factory()->create(['user_id' => $owner->id]);
        YoyuTask::factory()->create();

        $this->assertSame(1, YoyuTask::query()->withoutUserScope()->where('user_id', $owner->id)->count());
    }
}
