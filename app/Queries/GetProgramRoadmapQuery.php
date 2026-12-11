<?php

namespace App\Queries;

use App\Domain\Yoyu\Support\UserTimezoneResolver;
use App\Models\Program;
use App\Models\ProgramDayTemplate;
use App\Models\ProgramStepItem;
use App\Models\ProgramWeek;
use App\Models\ProgramWeekItemPrescription;
use App\Models\User;
use App\Services\Programs\ProgramPrescriptionResolver;
use Illuminate\Support\Carbon;

class GetProgramRoadmapQuery
{
    public function __construct(
        private readonly UserTimezoneResolver $timezoneResolver,
        private readonly ProgramPrescriptionResolver $prescriptionResolver,
    ) {}

    /**
     * フェーズ帯 + 週タブ + 週ごとの処方（DAY ごとに全種目）+ DAY 構成を返す（docs/product/screens/programs.md「ロードマップの処方の表示」）。
     * 処方は当日のプラン生成と同じ規則（ProgramPrescriptionResolver）で週ごとに解決する。比率の重量は今日時点の 1RM で換算する。
     *
     * @return array<string, mixed>
     */
    public function handle(User $user, Program $program): array
    {
        $version = $program->activeVersion()
            ->with([
                'phases.weeks',
                'weeks',
                'dayTemplates' => fn ($query) => $query->orderBy('sort_order'),
                'dayTemplates.steps' => fn ($query) => $query->orderBy('sort_order'),
                'dayTemplates.steps.choiceOption',
                'dayTemplates.steps.items' => fn ($query) => $query->orderBy('sort_order'),
                'dayTemplates.steps.items.routineItem',
                'dayTemplates.steps.items.weekPrescriptions',
            ])
            ->firstOrFail();

        $today = Carbon::parse($this->timezoneResolver->todayDateString($user));
        $currentWeek = $version->weekFor($today);

        return [
            'version' => [
                'id' => $version->id,
                'version_number' => $version->version_number,
                'starts_on' => $version->starts_on->toDateString(),
                'ends_on' => $version->ends_on->toDateString(),
                'current_week_number' => $currentWeek?->week_number,
            ],
            'phases' => $version->phases->map(fn ($phase) => [
                'id' => $phase->id,
                'name' => $phase->name,
                'intent' => $phase->intent->value,
                'week_numbers' => $phase->weeks->pluck('week_number')->values()->all(),
                'progression_conditions' => $phase->progression_conditions,
            ])->values()->all(),
            'weeks' => $version->weeks->map(fn (ProgramWeek $week) => [
                'id' => $week->id,
                'week_number' => $week->week_number,
                'starts_on' => $week->starts_on->toDateString(),
                'intent' => $week->intent,
                'days' => $version->dayTemplates
                    ->map(fn (ProgramDayTemplate $day) => [
                        'code' => $day->code,
                        'name' => $day->name,
                        'rows' => $this->rows($user, $day, $week, $today),
                    ])
                    ->filter(fn (array $day): bool => $day['rows'] !== [])
                    ->values()
                    ->all(),
            ])->values()->all(),
            'day_templates' => $version->dayTemplates->map(fn ($day) => [
                'id' => $day->id,
                'code' => $day->code,
                'name' => $day->name,
                'priority_tier' => $day->priority_tier->value,
                'assignment_mode' => $day->assignment_mode->value,
                'fixed_weekday' => $day->fixed_weekday,
                'estimated_minutes_min' => $day->estimated_minutes_min,
                'estimated_minutes_max' => $day->estimated_minutes_max,
                'is_optional' => $day->is_optional,
                'step_names' => $day->steps->pluck('name')->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * その週の DAY の種目ごとの処方。
     *
     * @return list<array<string, mixed>>
     */
    private function rows(User $user, ProgramDayTemplate $day, ProgramWeek $week, Carbon $today): array
    {
        $rows = [];

        foreach ($day->steps as $step) {
            /** @var ProgramStepItem $item */
            foreach ($step->items as $item) {
                /** @var ProgramWeekItemPrescription|null $prescription */
                $prescription = $item->weekPrescriptions->first(
                    fn (ProgramWeekItemPrescription $row): bool => $row->program_week_id === $week->id,
                );
                $resolved = $this->prescriptionResolver->resolve($user, $item, $prescription, $today);

                $rows[] = [
                    'id' => $item->id,
                    'item_name' => $item->routineItem->name,
                    'option_label' => $step->choiceOption?->label,
                    'is_test' => $resolved['is_test'],
                    'target_load' => $resolved['target_load'],
                    'load_unit' => $resolved['load_unit'],
                    'percent_of_reference' => $resolved['percent_of_reference'],
                    'reference_missing' => $resolved['reference_missing'],
                    'target_blocks' => $resolved['target_blocks'],
                    'target_amount' => $resolved['target_amount'],
                    'amount_unit' => $resolved['amount_unit'],
                    'rpe_target' => $resolved['rpe_target'],
                    'tempo' => $item->tempo,
                    'intent' => $resolved['prescription_intent'],
                    'note' => $resolved['prescription_note'],
                    'item_note' => $item->note,
                ];
            }
        }

        return $rows;
    }
}
