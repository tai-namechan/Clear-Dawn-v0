<?php

namespace App\Http\Requests\Today;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 旧 /today の入力。日付は転送先の /routines へ引き継ぐ。
 */
class ShowTodayRequest extends FormRequest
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
            // /routines と同じ YYYY-MM-DD だけを受け付ける（転送先でそのまま解釈できる形）。
            'date' => ['sometimes', 'date_format:Y-m-d'],
        ];
    }
}
