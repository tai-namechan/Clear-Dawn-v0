<?php

namespace App\Http\Requests\Yoyu;

use App\Domain\Yoyu\Services\YoyuChatService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * ヨユウの AI 秘書へのメッセージ。history はこれまでの会話（古い順）。
 */
class YoyuChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:4000'],
            'history' => ['nullable', 'array', 'max:'.YoyuChatService::HISTORY_LIMIT],
            'history.*.role' => ['required', 'string', 'in:user,assistant'],
            'history.*.content' => ['required', 'string', 'max:4000'],
        ];
    }

    /**
     * 検証済みの会話履歴。
     *
     * @return list<array{role: string, content: string}>
     */
    public function history(): array
    {
        /** @var list<array{role: string, content: string}> $history */
        $history = array_values($this->validated('history') ?? []);

        return $history;
    }
}
