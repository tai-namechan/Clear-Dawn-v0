<?php

namespace App\Http\Requests\Programs;

use App\Services\PlanImport\ImportPlanService;
use App\Services\PlanImport\PlanImportValidator;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * プレビューで確かめた計画を登録する。同じ名前のプログラムがあるときの扱いと、既存の種目を使うかを選ぶ。
 * 選んだ種目が今も使えるかは、登録のときに PlanImportItemMatcher が照らし直す。
 */
class StorePlanImportRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'size:40'],
            'mode' => ['required', 'string', Rule::in([ImportPlanService::MODE_NEW, ImportPlanService::MODE_VERSION])],
            'items' => ['sometimes', 'array', 'max:'.PlanImportValidator::MAX_LIBRARY_ITEMS],
            'items.*' => ['string', 'max:26'],
            'accept_ignored' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * 種目の key => 既存の種目の ID か "new"（PlanImportItemMatcher::CHOICE_NEW）。
     *
     * 数字だけの key（"123"）は PHP の配列で整数の key になるので、整数の key も受け付ける。
     *
     * @return array<array-key, string>
     */
    public function itemChoices(): array
    {
        $choices = [];

        foreach ((array) $this->validated('items', []) as $key => $choice) {
            if (is_string($choice) && $choice !== '') {
                $choices[$key] = $choice;
            }
        }

        return $choices;
    }

    public function acceptsIgnoredFields(): bool
    {
        return $this->boolean('accept_ignored');
    }
}
