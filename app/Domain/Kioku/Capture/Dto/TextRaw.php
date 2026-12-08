<?php

namespace App\Domain\Kioku\Capture\Dto;

use App\Domain\Kioku\Capture\CaptureChannel;
use App\Domain\Kioku\Capture\RawKind;
use Carbon\CarbonInterface;

readonly class TextRaw extends CapturedRaw
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        int $userId,
        ?string $clientCaptureId,
        CaptureChannel $captureChannel,
        CarbonInterface $capturedAt,
        public string $text,
        bool $sensitive = false,
        array $metadata = [],
    ) {
        parent::__construct(
            userId: $userId,
            clientCaptureId: $clientCaptureId,
            rawKind: RawKind::Text,
            captureChannel: $captureChannel,
            capturedAt: $capturedAt,
            sensitive: $sensitive,
            metadata: $metadata,
        );
    }

    /**
     * テキストの記憶として memories.source_type に保存する値。
     *
     * 呼び出し元が legacy_source_type で入口を名乗れるのは、画面で出所を区別して
     * 表示する入口（YOYU_FOCUS: ヨユウの「頭の中」）だけ。それ以外はすべて manual。
     */
    public function legacySourceType(): string
    {
        return ($this->metadata['legacy_source_type'] ?? null) === self::YOYU_FOCUS_SOURCE
            ? self::YOYU_FOCUS_SOURCE
            : 'manual';
    }

    /** ヨユウ「頭の中」から保存した記憶の source_type。 */
    public const YOYU_FOCUS_SOURCE = 'yoyu';
}
