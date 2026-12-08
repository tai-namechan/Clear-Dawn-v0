<?php

namespace App\Domain\Yoyu\Services;

use App\Domain\Kioku\Capture\Dto\TextRaw;
use App\Domain\Kioku\Services\CaptureMemoryService;
use App\Domain\Yoyu\Enums\YoyuFocusStatus;
use App\Domain\Yoyu\Models\YoyuFocusItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * ヨユウ「頭の中」に書いた内容を保存する。
 *
 * 原文はキオクの共通の保存経路（CaptureMemoryService）で Memory として保存し、
 * ヨユウ側には状態だけを持つ YoyuFocusItem を作る。共通経路を通すことで、
 * 原文の保存・AI 整理・（有効なら）検索用ベクトル生成がほかの入口と同じになる。
 */
final class CaptureFocusItemService
{
    public function __construct(
        private CaptureMemoryService $captureMemory,
    ) {}

    /**
     * 原文を記憶として保存し、「頭の中」の項目を1件作る。
     *
     * 記憶と項目は同じトランザクションで作る（片方だけ残らない）。
     * AI 整理のジョブはコミット後に1回だけ投入される（CaptureMemoryService 側の処理）。
     */
    public function capture(User $user, string $text): YoyuFocusItem
    {
        return DB::transaction(function () use ($user, $text): YoyuFocusItem {
            $memory = $this->captureMemory->captureText(
                user: $user,
                rawContent: $text,
                sourceType: TextRaw::YOYU_FOCUS_SOURCE,
            )['memory'];

            return YoyuFocusItem::query()->create([
                'user_id' => $user->id,
                'memory_id' => $memory->id,
                'status' => YoyuFocusStatus::Open->value,
            ]);
        });
    }
}
