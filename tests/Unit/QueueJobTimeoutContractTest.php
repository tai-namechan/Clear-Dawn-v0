<?php

namespace Tests\Unit;

use App\Support\QueueLimits;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Str;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * 本番の Managed queue（Flex）は 1 つのジョブを最長 90 秒で打ち切る。打ち切られると failed() が
 * 呼ばれず記録が途中のまま残るので、ジョブの $timeout と、中で待つ通信の時間切れが上限
 * （QueueLimits::JOB_TIMEOUT_SECONDS）に収まっていることを確かめる。
 */
class QueueJobTimeoutContractTest extends TestCase
{
    public function test_every_queued_job_finishes_within_the_managed_queue_limit(): void
    {
        $checked = 0;

        foreach (Finder::create()->files()->in(app_path())->name('*Job.php') as $file) {
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], Str::after($file->getRealPath(), app_path().DIRECTORY_SEPARATOR));

            if (! class_exists($class) || ! is_subclass_of($class, ShouldQueue::class)) {
                continue;
            }

            $defaults = (new ReflectionClass($class))->getDefaultProperties();
            $timeout = $defaults['timeout'] ?? null;

            $this->assertNotNull($timeout, "{$class} に \$timeout がありません（ワーカーの既定に任せず、上限内の値を書く）。");
            $this->assertLessThanOrEqual(QueueLimits::JOB_TIMEOUT_SECONDS, $timeout, "{$class} の \$timeout が上限を超えています。");
            $checked++;
        }

        $this->assertGreaterThan(0, $checked);
    }

    public function test_outbound_calls_time_out_before_the_job_does(): void
    {
        $aiWorstCase = (int) config('ai.timeout') + (int) config('ai.connect_timeout');

        $this->assertLessThan(QueueLimits::JOB_TIMEOUT_SECONDS, $aiWorstCase, 'AI の通信の時間切れがジョブの上限より長い。');
        $this->assertLessThan(QueueLimits::JOB_TIMEOUT_SECONDS, (int) config('kioku.transcription.timeout_seconds'), '文字起こしの時間切れがジョブの上限より長い。');
    }
}
