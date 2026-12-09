<?php

namespace App\Http\Requests\Yoyu;

use App\Domain\Yoyu\Enums\YoyuFocusStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * ヨユウ「頭の中」の項目の更新。convert_to_task が true ならタスクに変換し、status は使わない。
 */
class UpdateYoyuFocusRequest extends FormRequest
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
            'status' => ['required', 'string', Rule::in(YoyuFocusStatus::values())],
            'convert_to_task' => ['nullable', 'boolean'],
        ];
    }

    /**
     * タスクへの変換を求められたか。
     */
    public function wantsTaskConversion(): bool
    {
        return $this->boolean('convert_to_task');
    }
}
