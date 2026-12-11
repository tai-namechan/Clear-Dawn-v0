<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 活動テンプレートの繰り返し設定。曜日が空なら「しない」（設定を消す）。
 */
class UpdateRoutineRepeatRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'weekdays' => ['present', 'array', 'max:7'],
            'weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'starts_on' => ['required_with:weekdays.0', 'nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'starts_on.required_with' => '開始日を選んでください。',
            'ends_on.after_or_equal' => '終了日は開始日以降にしてください。',
        ];
    }

    /**
     * @return list<int> 1=月〜7=日 の並び（重複なし・小さい順）
     */
    public function weekdays(): array
    {
        $weekdays = array_map('intval', (array) $this->validated('weekdays', []));
        sort($weekdays);

        return array_values(array_unique($weekdays));
    }
}
