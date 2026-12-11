<?php

namespace App\Http\Requests\Issues;

use App\Enums\IssueStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * ボードから状態だけを変える。画面が読んだ revision を添える（ほかの画面での変更を上書きしない）。
 */
class UpdateIssueStatusRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::enum(IssueStatus::class)],
            'revision' => ['required', 'integer', 'min:1'],
        ];
    }

    public function status(): IssueStatus
    {
        return IssueStatus::from((string) $this->validated('status'));
    }

    public function revision(): int
    {
        return (int) $this->validated('revision');
    }
}
