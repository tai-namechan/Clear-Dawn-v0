<?php

namespace App\Http\Requests\Yoyu;

use Illuminate\Foundation\Http\FormRequest;

/**
 * ヨユウ「頭の中」に書き出す内容の入力。
 */
class StoreYoyuFocusRequest extends FormRequest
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
            'text' => ['required', 'string', 'max:10000'],
        ];
    }
}
