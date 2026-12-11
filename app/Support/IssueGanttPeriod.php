<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * ガントに出す期間（issues-proposal.md §7.5）。
 *
 * - 週: 指定日を含む週の月曜から 4 週（28 日）。前後は 1 週ずつ動かす。
 * - 月: 指定日を含む月の 1 日から 6 か月。前後は 1 か月ずつ動かす。
 */
final class IssueGanttPeriod
{
    public const VIEW_WEEK = 'week';

    public const VIEW_MONTH = 'month';

    /** @var list<string> */
    public const VIEWS = [self::VIEW_WEEK, self::VIEW_MONTH];

    private const WEEKS = 4;

    private const MONTHS = 6;

    private function __construct(
        public readonly string $view,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {}

    /**
     * @param  self::VIEW_*  $view
     * @param  CarbonImmutable  $anchor  この日を含む期間にする
     */
    public static function for(string $view, CarbonImmutable $anchor): self
    {
        if ($view === self::VIEW_MONTH) {
            $start = $anchor->startOfMonth();

            return new self($view, $start, $start->addMonthsNoOverflow(self::MONTHS)->subDay());
        }

        $start = $anchor->startOfWeek(CarbonImmutable::MONDAY);

        return new self(self::VIEW_WEEK, $start, $start->addWeeks(self::WEEKS)->subDay());
    }

    /**
     * 1 つ前の期間の基準日。
     */
    public function previous(): CarbonImmutable
    {
        return $this->view === self::VIEW_MONTH ? $this->start->subMonthNoOverflow() : $this->start->subWeek();
    }

    /**
     * 1 つ後の期間の基準日。
     */
    public function next(): CarbonImmutable
    {
        return $this->view === self::VIEW_MONTH ? $this->start->addMonthNoOverflow() : $this->start->addWeek();
    }
}
