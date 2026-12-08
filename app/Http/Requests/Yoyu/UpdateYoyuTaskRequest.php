<?php

namespace App\Http\Requests\Yoyu;

use App\Domain\Yoyu\Enums\YoyuTaskStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * ヨユウのタスクの状態・見積もりの更新。どちらか一方は必須。
 */
class UpdateYoyuTaskRequest extends FormRequest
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
            'status' => ['sometimes', 'required', 'string', Rule::in(YoyuTaskStatus::values())],
            'estimate_minutes' => ['sometimes', 'required', 'integer', 'min:5', 'max:480'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->has('status') && ! $this->has('estimate_minutes')) {
                $validator->errors()->add('status', 'status または estimate_minutes のいずれかが必要です。');
            }
        });
    }
}
