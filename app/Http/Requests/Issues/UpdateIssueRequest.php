<?php

namespace App\Http\Requests\Issues;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * 課題の編集。画面が読んだ revision を一緒に送る（ほかの画面での変更を上書きしないため）。
 */
class UpdateIssueRequest extends IssueAttributesRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'revision' => ['required', 'integer', 'min:1']];
    }
}
