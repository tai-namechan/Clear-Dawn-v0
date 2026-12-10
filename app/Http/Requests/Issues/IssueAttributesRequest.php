<?php

namespace App\Http\Requests\Issues;

use App\Enums\IssueStatus;
use App\Models\Issue;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * 課題の項目（作成と編集で共通）。タイトルと状態だけが必須で、ほかは空欄なら NULL のまま。
 * 親・カテゴリー・目標は自分のものだけ選べる（親子の深さは IssueHierarchyGuard が確かめる）。
 */
abstract class IssueAttributesRequest extends FormRequest
{
    public const MAX_DESCRIPTION = 20000;

    /** 見積の上限（1 年分の分） */
    public const MAX_ESTIMATE_MINUTES = 525600;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $userId = $this->user()->id;

        return [
            'title' => ['required', 'string', 'max:255'],
            'status' => ['required', 'string', Rule::enum(IssueStatus::class)],
            'description' => ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION],
            'parent_issue_id' => ['nullable', 'ulid', Rule::exists('issues', 'id')->where('user_id', $userId)],
            'life_area_id' => ['nullable', 'ulid', $this->ownedAndUsable('life_areas', $userId, 'life_area_id')],
            'goal_id' => ['nullable', 'ulid', $this->ownedAndUsable('goals', $userId, 'goal_id')],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'priority' => ['nullable', 'string', 'max:30'],
            'estimate_minutes' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_ESTIMATE_MINUTES],
        ];
    }

    /**
     * 自分のもので、削除されていないこと。ただし編集では、いま付いている参照はそのまま残せる
     * （あとから目標やカテゴリーが削除されても、タイトルだけの変更などで外させないため）。新しく選ぶものは削除済みを拒否する。
     */
    private function ownedAndUsable(string $table, int $userId, string $field): Exists
    {
        $issue = $this->route('issue');
        $current = $issue instanceof Issue ? $issue->getAttribute($field) : null;

        return Rule::exists($table, 'id')
            ->where('user_id', $userId)
            ->where(fn (Builder $query) => $query
                ->whereNull('deleted_at')
                ->when($current !== null, fn (Builder $inner) => $inner->orWhere('id', $current)));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'タイトルを入れてください。',
            'status.required' => '状態を選んでください。',
            'parent_issue_id.exists' => '親にする課題が見つかりません。',
            'life_area_id.exists' => 'カテゴリーが見つかりません。',
            'goal_id.exists' => '目標が見つかりません。',
            'due_on.after_or_equal' => '期日は開始日以降にしてください。',
        ];
    }

    /**
     * 課題に保存する項目（空欄は NULL）。
     *
     * @return array<string, mixed>
     */
    public function issueAttributes(): array
    {
        $validated = $this->validated();

        return [
            'title' => $validated['title'],
            'status' => IssueStatus::from($validated['status']),
            'description' => $validated['description'] ?? null,
            'parent_issue_id' => $validated['parent_issue_id'] ?? null,
            'life_area_id' => $validated['life_area_id'] ?? null,
            'goal_id' => $validated['goal_id'] ?? null,
            'starts_on' => $validated['starts_on'] ?? null,
            'due_on' => $validated['due_on'] ?? null,
            'priority' => $validated['priority'] ?? null,
            'estimate_minutes' => isset($validated['estimate_minutes']) ? (int) $validated['estimate_minutes'] : null,
        ];
    }
}
