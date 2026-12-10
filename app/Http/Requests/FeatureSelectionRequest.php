<?php

namespace App\Http\Requests;

use App\Enums\AppFeature;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 使う機能の選択（初回の選択画面と設定 > 機能で共通）。1 つ以上選ぶ。
 */
class FeatureSelectionRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'features' => ['required', 'array', 'min:1'],
            'features.*' => ['required', 'string', 'distinct', Rule::enum(AppFeature::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'features.required' => '使う機能を 1 つ以上選んでください。',
            'features.min' => '使う機能を 1 つ以上選んでください。',
        ];
    }

    /**
     * 選んだ機能を決まった順番（ナビの順）で返す。
     *
     * @return list<AppFeature>
     */
    public function selectedFeatures(): array
    {
        $chosen = $this->validated('features');

        return array_values(array_filter(
            AppFeature::cases(),
            fn (AppFeature $feature): bool => in_array($feature->value, $chosen, true),
        ));
    }
}
