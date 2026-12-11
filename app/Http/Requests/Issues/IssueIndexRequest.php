<?php

namespace App\Http\Requests\Issues;

use App\Enums\IssueStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 課題の検索条件（URL の query が正。一覧・ボード・ガント・状況で共有する。issues-proposal.md I10）。
 */
class IssueIndexRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'array'],
            'status.*' => ['string', Rule::enum(IssueStatus::class)],
            'life_area' => ['nullable', 'string', 'max:26'],
            'goal' => ['nullable', 'string', 'max:26'],
            'due' => ['nullable', Rule::in(['none', 'overdue'])],
            'priority' => ['nullable', Rule::in(['none'])],
            'archived' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array{q: string|null, status: list<string>, life_area: string|null, goal: string|null, due: string|null, priority: string|null, archived: bool}
     */
    public function filters(): array
    {
        $validated = $this->validated();
        $q = isset($validated['q']) ? trim($validated['q']) : '';

        return [
            'q' => $q === '' ? null : $q,
            'status' => array_values(array_unique($validated['status'] ?? [])),
            'life_area' => $validated['life_area'] ?? null,
            'goal' => $validated['goal'] ?? null,
            'due' => $validated['due'] ?? null,
            'priority' => $validated['priority'] ?? null,
            'archived' => (bool) ($validated['archived'] ?? false),
        ];
    }
}
