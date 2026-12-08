<?php

namespace App\Domain\Kioku\Services;

use App\Domain\Kioku\Models\KiokuActionExport;
use App\Domain\Kioku\Models\Memory;
use App\Domain\Yoyu\Models\YoyuTask;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * キオクの記憶を、利用者の明示的な操作でほかの製品へ書き出す。
 *
 * - ヨユウへ: 記憶からタスクを1件作る。
 * - Clear Dawn へ: AI 相談で使う文脈（タイトル・要約・次の一手）を書き出したという
 *   記録を残す。Clear Dawn の目標やタスクに紐付けるものではない（target_id は記憶自身の ID）。
 *
 * どちらも記憶×書き出し先ごとに1回だけ（kioku_action_exports の一意制約）。
 * 2回目以降と、同時に送られた2つ目の要求には、1回目の結果を返す。
 * 機密の記憶と、機能が無効な環境では書き出さない。
 */
final class MemoryActionExportService
{
    public const TARGET_YOYU = 'yoyu_task';

    public const TARGET_CLEAR_DAWN = 'clear_dawn_context';

    /**
     * 記憶からヨユウのタスクを1件作る（記憶ごとに1回だけ）。
     *
     * タスクと書き出し記録は同じトランザクションで作る。同時に2回送られて一意制約に
     * 当たった側は、作りかけのタスクごと取り消して1回目の結果を返す。
     *
     * @return array{created: bool, target_id: string, export: KiokuActionExport}
     *
     * @throws RuntimeException 機能が無効、または機密の記憶のとき
     */
    public function sendToYoyu(Memory $memory): array
    {
        $this->assertExportable($memory);

        $existing = $this->existingExport($memory, self::TARGET_YOYU);
        if ($existing !== null) {
            return ['created' => false, 'target_id' => (string) $existing->target_id, 'export' => $existing];
        }

        try {
            return $this->createYoyuTask($memory);
        } catch (UniqueConstraintViolationException) {
            $winner = $this->existingExport($memory, self::TARGET_YOYU);
            if ($winner === null) {
                throw new RuntimeException('Export conflicted but no existing export was found.');
            }

            return ['created' => false, 'target_id' => (string) $winner->target_id, 'export' => $winner];
        }
    }

    /**
     * タスクと書き出し記録を作る。
     *
     * @return array{created: bool, target_id: string, export: KiokuActionExport}
     */
    private function createYoyuTask(Memory $memory): array
    {
        return DB::transaction(function () use ($memory): array {
            $structured = is_array($memory->structured_data) ? $memory->structured_data : [];
            $title = trim((string) ($memory->title ?: 'キオクからのタスク'));
            $task = YoyuTask::query()->create([
                'user_id' => $memory->user_id,
                'title' => mb_substr($title, 0, 200),
                'category' => 'kioku',
                'priority' => 'normal',
            ]);

            $export = KiokuActionExport::query()->create([
                'user_id' => $memory->user_id,
                'memory_id' => $memory->id,
                'target' => self::TARGET_YOYU,
                'target_id' => $task->id,
            ]);

            return ['created' => true, 'target_id' => $task->id, 'export' => $export];
        });
    }

    /**
     * Clear Dawn の AI 相談で使う文脈を書き出す（記憶ごとに1回だけ記録する）。
     *
     * 目標・タスクへの紐付けは行わない。preview は相談に渡す文脈の本文。
     *
     * @return array{created: bool, target_id: string, export: KiokuActionExport, preview: string}
     *
     * @throws RuntimeException 機能が無効、または機密の記憶のとき
     */
    public function sendToClearDawn(Memory $memory): array
    {
        $this->assertExportable($memory);

        $existing = $this->existingExport($memory, self::TARGET_CLEAR_DAWN);

        $preview = $this->clearDawnPreview($memory);

        if ($existing !== null) {
            return [
                'created' => false,
                'target_id' => (string) $existing->target_id,
                'export' => $existing,
                'preview' => $preview,
            ];
        }

        try {
            $export = KiokuActionExport::query()->create([
                'user_id' => $memory->user_id,
                'memory_id' => $memory->id,
                'target' => self::TARGET_CLEAR_DAWN,
                'target_id' => $memory->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            $winner = $this->existingExport($memory, self::TARGET_CLEAR_DAWN);
            if ($winner === null) {
                throw new RuntimeException('Export conflicted but no existing export was found.');
            }

            return ['created' => false, 'target_id' => (string) $winner->target_id, 'export' => $winner, 'preview' => $preview];
        }

        return [
            'created' => true,
            'target_id' => $memory->id,
            'export' => $export,
            'preview' => $preview,
        ];
    }

    /**
     * この記憶をこの書き出し先へ書き出した記録（無ければ null）。
     */
    private function existingExport(Memory $memory, string $target): ?KiokuActionExport
    {
        return KiokuActionExport::query()
            ->withoutUserScope()
            ->where('user_id', $memory->user_id)
            ->where('memory_id', $memory->id)
            ->where('target', $target)
            ->first();
    }

    /**
     * 書き出してよい記憶か確かめる。
     *
     * @throws RuntimeException
     */
    private function assertExportable(Memory $memory): void
    {
        if (! config('kioku.action_export.enabled', false)) {
            throw new RuntimeException('Action export is disabled.');
        }

        if ($memory->sensitive) {
            throw new RuntimeException('Sensitive memories require an explicit non-automated path and are blocked here.');
        }
    }

    /**
     * Clear Dawn の相談に渡す文脈の本文（タイトル・要約・次の一手を空行でつなぐ）。
     */
    private function clearDawnPreview(Memory $memory): string
    {
        $parts = array_filter([
            $memory->title,
            $memory->summary,
            is_array($memory->structured_data) ? ($memory->structured_data['next_action'] ?? null) : null,
        ]);

        return implode("\n\n", array_map(static fn ($p) => (string) $p, $parts));
    }
}
