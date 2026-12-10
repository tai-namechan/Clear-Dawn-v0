<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AppTheme;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AppearanceUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 設定 > 外観（見た目のテーマ。docs/design/theme-system.md）。
 */
class AppearanceController extends Controller
{
    /**
     * テーマの一覧と、いま選んでいるテーマを表示する。
     */
    public function edit(): Response
    {
        return Inertia::render('settings/Appearance', [
            'themes' => AppTheme::options(),
        ]);
    }

    /**
     * 選んだテーマを保存する。画面側は保存を待たずに見た目を切り替えている。
     */
    public function update(AppearanceUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->theme = AppTheme::from($request->validated('theme'));
        $user->save();

        return to_route('appearance.edit');
    }
}
