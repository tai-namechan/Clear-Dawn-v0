<?php

namespace Tests\Unit;

use App\Enums\ThemeSeason;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ThemeSeasonTest extends TestCase
{
    /**
     * @return array<string, array{string, ThemeSeason}>
     */
    public static function boundaries(): array
    {
        return [
            '2 月末は冬' => ['2026-02-28', ThemeSeason::Winter],
            '3 月 1 日から春' => ['2026-03-01', ThemeSeason::Spring],
            '5 月末は春' => ['2026-05-31', ThemeSeason::Spring],
            '6 月 1 日から夏' => ['2026-06-01', ThemeSeason::Summer],
            '8 月末は夏' => ['2026-08-31', ThemeSeason::Summer],
            '9 月 1 日から秋' => ['2026-09-01', ThemeSeason::Autumn],
            '11 月末は秋' => ['2026-11-30', ThemeSeason::Autumn],
            '12 月 1 日から冬' => ['2026-12-01', ThemeSeason::Winter],
            '1 月は冬' => ['2027-01-15', ThemeSeason::Winter],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_season_switches_on_the_first_day_of_march_june_september_and_december(string $date, ThemeSeason $expected): void
    {
        $this->assertSame($expected, ThemeSeason::forDate(CarbonImmutable::parse($date)));
    }
}
