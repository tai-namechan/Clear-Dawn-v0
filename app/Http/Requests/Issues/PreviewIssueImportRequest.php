<?php

namespace App\Http\Requests\Issues;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 取り込む課題（ファイルか貼り付け。JSON か CSV。docs/product/issue-import.md）。中身の検証は IssueImportValidator が行う。
 */
class PreviewIssueImportRequest extends FormRequest
{
    /** ファイルと貼り付けの上限（1MB）。 */
    public const MAX_KILOBYTES = 1024;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['nullable', 'required_without:content', 'file', 'max:'.self::MAX_KILOBYTES, 'mimetypes:application/json,text/plain,text/csv,application/csv'],
            'content' => ['nullable', 'required_without:file', 'string', 'max:'.(self::MAX_KILOBYTES * 1024)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required_without' => 'ファイルを選ぶか、中身を貼り付けてください。',
            'content.required_without' => 'ファイルを選ぶか、中身を貼り付けてください。',
            'file.max' => 'ファイルは 1MB までです。',
            'content.max' => '貼り付ける中身は 1MB までです。',
            'file.mimetypes' => 'JSON（.json）か CSV（.csv）のファイルを選んでください。',
        ];
    }

    /**
     * 取り込む中身（ファイルを優先する）。
     */
    public function importText(): string
    {
        $file = $this->file('file');

        return $file !== null ? (string) $file->get() : (string) $this->validated('content');
    }
}
