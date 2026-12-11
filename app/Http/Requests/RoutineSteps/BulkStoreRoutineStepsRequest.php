<?php

namespace App\Http\Requests\RoutineSteps;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 種目をまとめてテンプレートに足す（チェックした順に、末尾へ）。
 */
class BulkStoreRoutineStepsRequest extends FormRequest
{
    public const MAX_ITEMS = 30;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'routine_item_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'routine_item_ids.*' => [
                'ulid',
                'distinct',
                Rule::exists('routine_items', 'id')->where(fn ($query) => $query->where('user_id', $this->user()?->id)->whereNull('deleted_at')),
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function itemIds(): array
    {
        return array_values(array_map('strval', (array) $this->validated('routine_item_ids')));
    }
}
