<?php

namespace App\Http\Requests\Yoyu;

use App\Domain\Yoyu\Enums\YoyuTaskStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * ヨユウのタスク追加の入力。状態・見積もりを省略するとモデルの既定値になる。
 */
class StoreYoyuTaskRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'estimate_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'status' => ['nullable', 'string', Rule::in(YoyuTaskStatus::values())],
        ];
    }
}
