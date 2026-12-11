<?php

namespace App\Http\Requests\Programs;

use App\Services\PlanImport\ImportPlanService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * プレビューで確かめた計画を登録する。同じ名前のプログラムがあるときの扱いを選ぶ。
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
            // 登録を押した画面が見ていた登録先の指紋（ImportPlanService::targetFingerprint）
            'target' => ['required', 'string', 'size:64'],
        ];
    }
}
