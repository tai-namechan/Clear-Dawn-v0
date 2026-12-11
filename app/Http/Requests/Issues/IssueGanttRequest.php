<?php

namespace App\Http\Requests\Issues;

use App\Support\IssueGanttPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * ガントの検索条件。一覧と同じ条件（IssueIndexRequest）に、表示の単位（週・月）と期間の基準日を足す。
 */
class IssueGanttRequest extends IssueIndexRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'view' => ['nullable', Rule::in(IssueGanttPeriod::VIEWS)],
            'start' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @param  CarbonImmutable  $today  利用者のタイムゾーンでの今日（基準日がなければ今日を含む期間にする）
     */
    public function period(CarbonImmutable $today): IssueGanttPeriod
    {
        $start = $this->validated('start');

        return IssueGanttPeriod::for(
            $this->validated('view') ?? IssueGanttPeriod::VIEW_WEEK,
            is_string($start) ? CarbonImmutable::createFromFormat('!Y-m-d', $start) ?? $today : $today,
        );
    }
}
