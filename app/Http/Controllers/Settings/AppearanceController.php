<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AppTheme;
use App\Enums\ThemeSeason;
use App\Enums\ThemeSport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AppearanceUpdateRequest;
use App\Support\ColorThemeResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 設定 > 外観（見た目のテーマ。docs/design/theme-system.md）。
 */
class AppearanceController extends Controller
{
    /**
     * テーマ・季節・競技の選択肢と、いま選んでいるものを表示する。
     */
    public function edit(Request $request, ColorThemeResolver $resolver): Response
    {
        $user = $request->user();

        return Inertia::render('settings/Appearance', [
            'themes' => AppTheme::options(),
            'seasons' => ThemeSeason::options(),
            'sports' => ThemeSport::options(),
            'selection' => [
                'theme' => $user->theme->value,
                'season' => $user->theme_season->value,
                'sport' => $user->theme_sport->value,
            ],
            // 「季節に合わせる」をすぐ反映するための、利用者のタイムゾーンでの今日の季節
            'currentSeason' => $resolver->currentSeason($user)->value,
        ]);
    }

    /**
     * 選んだテーマ（と季節・競技）を保存する。画面側は保存を待たずに見た目を切り替えている。
     */
    public function update(AppearanceUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->theme = AppTheme::from($request->validated('theme'));

        if ($request->has('season')) {
            $user->theme_season = ThemeSeason::from($request->validated('season'));
        }

        if ($request->has('sport')) {
            $user->theme_sport = ThemeSport::from($request->validated('sport'));
        }

        $user->save();

        return to_route('appearance.edit');
    }
}
