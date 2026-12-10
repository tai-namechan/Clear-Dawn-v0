<?php

namespace App\Http\Requests\Settings;

use App\Enums\AppTheme;
use App\Enums\ThemeSeason;
use App\Enums\ThemeSport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AppearanceUpdateRequest extends FormRequest
{
    /**
     * 季節・競技は、送られてきたときだけ変える（設定画面はいつも 3 つまとめて送る）。
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'theme' => ['required', 'string', Rule::enum(AppTheme::class)],
            'season' => ['sometimes', 'required', 'string', Rule::enum(ThemeSeason::class)],
            'sport' => ['sometimes', 'required', 'string', Rule::enum(ThemeSport::class)],
        ];
    }
}
