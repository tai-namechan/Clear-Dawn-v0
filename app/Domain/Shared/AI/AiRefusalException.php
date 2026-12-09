<?php

namespace App\Domain\Shared\AI;

use RuntimeException;

/**
 * AI が安全上の理由で応答を断った（stop_reason: refusal）。
 *
 * 断られた呼び出しも課金されるため、AiGateway は料金を確定させてからこの例外を投げる。
 * 呼び出し側は通常の失敗と同じように扱えばよい（RuntimeException の子）。
 */
final class AiRefusalException extends RuntimeException
{
    /**
     * @param  string|null  $category  断った分類（cyber / bio / frontier_llm / general_harms など。無いこともある）
     */
    public function __construct(
        public readonly ?string $category = null,
        public readonly string $failureCode = 'refusal',
    ) {
        parent::__construct('AI declined the request'.($category !== null ? " ({$category})." : '.'));
    }
}
