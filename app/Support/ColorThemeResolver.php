<?php

namespace App\Support;

use App\Domain\Yoyu\Support\UserTimezoneResolver;
use App\Enums\AppTheme;
use App\Enums\ThemeSeason;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * 利用者の見た目のテーマを、<html data-cd-theme> に入れる値に決める（docs/design/theme-system.md）。
 */
final class ColorThemeResolver
{
    public function __construct(private readonly UserTimezoneResolver $timezones) {}

    /**
     * 利用者のタイムゾーンでの、今日の季節。
     */
    public function currentSeason(?User $user = null): ThemeSeason
    {
        return ThemeSeason::forDate(CarbonImmutable::now($this->timezones->for($user)));
    }

    /**
     * 「季節に合わせる」なら今日の季節に置き換えた季節。
     */
    public function effectiveSeason(User $user): ThemeSeason
    {
        return $user->theme_season === ThemeSeason::Auto
            ? $this->currentSeason($user)
            : $user->theme_season;
    }

    public function colorThemeKey(?User $user): string
    {
        if ($user === null) {
            return AppTheme::Standard->value;
        }

        return $user->theme->colorThemeKey($this->effectiveSeason($user), $user->theme_sport);
    }
}
