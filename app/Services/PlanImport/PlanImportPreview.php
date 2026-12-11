<?php

namespace App\Services\PlanImport;

use App\Enums\DayAssignmentMode;
use App\Models\User;

/**
 * 取り込む前に見せる要約（docs/product/plan-import.md「画面の流れ」2）。検証を通ったファイルだけに使う。
 */
final class PlanImportPreview
{
    private const WEEKDAY_LABELS = [1 => '月', 2 => '火', 3 => '水', 4 => '木', 5 => '金', 6 => '土', 7 => '日'];

    private const PHASE_INTENT_LABELS = [
        'base' => '基礎',
        'deload' => '回復',
        'intensify' => '強化',
        'taper' => '調整',
        'test' => '測定',
    ];

    public function __construct(
        private readonly ImportPlanService $importer,
        private readonly PlanImportItemMatcher $itemMatcher,
    ) {}

    /**
     * @param  array<mixed>  $plan  PlanImportValidator を通った JSON
     * @return array{
     *     name: string,
     *     startsOn: string,
     *     endsOn: string,
     *     weekCount: int,
     *     phases: list<array{name: string, intent: string, weeks: string}>,
     *     days: list<array{code: string, name: string, when: string, stepCount: int, itemCount: int}>,
     *     items: array{total: int, reused: int, created: int},
     *     weekPrescriptionCount: int,
     *     constraintCount: int,
     *     existingProgram: array{id: string, name: string}|null,
     *     separateName: string|null,
     * }
     */
    public function summarize(User $user, array $plan): array
    {
        $reused = count($this->itemMatcher->match($user, $plan['items']));
        $existing = $this->importer->existingProgram($user, $plan['program']['name']);

        return [
            'name' => self::text($plan['program']['name']),
            'startsOn' => self::text($plan['schedule']['starts_on']),
            'endsOn' => self::text($plan['schedule']['ends_on']),
            'weekCount' => count($plan['weeks']),
            'phases' => array_values(array_map(fn (array $phase): array => [
                'name' => self::text($phase['name']),
                'intent' => self::PHASE_INTENT_LABELS[$phase['intent']] ?? self::text($phase['intent']),
                'weeks' => $this->weekRange($phase['weeks']),
            ], $plan['phases'])),
            'days' => array_values(array_map(fn (array $day): array => [
                'code' => self::text($day['code']),
                'name' => self::text($day['name']),
                'when' => match (DayAssignmentMode::from($day['assignment'])) {
                    DayAssignmentMode::WeekdayFixed => '毎週'.self::WEEKDAY_LABELS[$day['weekday']].'曜',
                    DayAssignmentMode::Sequential => '順番に',
                    DayAssignmentMode::Fallback => '手動で差し替え',
                },
                'stepCount' => count($day['steps']),
                'itemCount' => array_sum(array_map(fn (array $step): int => count($step['items']), $day['steps'])),
            ], $plan['days'])),
            'items' => [
                'total' => count($plan['items']),
                'reused' => $reused,
                'created' => count($plan['items']) - $reused,
            ],
            'weekPrescriptionCount' => count($plan['week_prescriptions'] ?? []),
            'constraintCount' => count($plan['constraints'] ?? []),
            'existingProgram' => $existing === null ? null : ['id' => $existing->id, 'name' => $existing->name],
            'separateName' => $existing === null ? null : $this->importer->separateName($user, $plan['program']['name']),
        ];
    }

    /**
     * @param  list<int>  $weeks
     */
    private function weekRange(array $weeks): string
    {
        sort($weeks);

        return count($weeks) === 1 || $weeks === range($weeks[0], $weeks[count($weeks) - 1])
            ? (count($weeks) === 1 ? "W{$weeks[0]}" : 'W'.$weeks[0].'〜W'.$weeks[count($weeks) - 1])
            : implode('・', array_map(fn (int $week): string => "W{$week}", $weeks));
    }

    /**
     * 検証を通った JSON の文字列の値（念のため、文字列でなければ空にする）。
     */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
