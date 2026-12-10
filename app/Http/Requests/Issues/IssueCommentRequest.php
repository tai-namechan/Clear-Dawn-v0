<?php

namespace App\Http\Requests\Issues;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * コメントの追加・訂正。訂正のときは画面が読んだ revision も送る。
 */
class IssueCommentRequest extends FormRequest
{
    public const MAX_BODY = 10000;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:'.self::MAX_BODY],
            'revision' => [$this->isMethod('patch') ? 'required' : 'prohibited', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['body.required' => 'コメントを入れてください。'];
    }
}
