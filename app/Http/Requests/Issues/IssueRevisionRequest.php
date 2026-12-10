<?php

namespace App\Http\Requests\Issues;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 画面が読んだ revision だけを送る操作（アーカイブ・戻す・コメントの削除）。
 */
class IssueRevisionRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['revision' => ['required', 'integer', 'min:1']];
    }

    public function revision(): int
    {
        return (int) $this->validated('revision');
    }
}
