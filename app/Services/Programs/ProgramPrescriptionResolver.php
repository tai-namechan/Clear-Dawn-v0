<?php

namespace App\Services\Programs;

use App\Models\PersonalProfileEntry;
use App\Models\ProgramStepItem;
use App\Models\ProgramWeekItemPrescription;
use App\Models\User;
use App\Support\LoadRounding;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * プログラムの種目の処方を、ある週・ある日について解決する（docs/product/screens/programs.md）。
 *
 * 当日のプラン生成（GenerateProgramDayPlansService）とロードマップの表示（GetProgramRoadmapQuery）が同じ規則を使う。
 * - 週別処方の値があればそれを、なければ種目の基本の処方を使う（値ごとに）。
 * - 重量は固定値を優先し、なければ「基準リフトの 1RM × 比」を 1.25kg 単位に丸める。1RM がなければ重量は決めない（0 にしない）。
 * - 量は基本の amount があればそれを、なければ回数（reps、単位 "reps"）を使う。
 *
 * 1RM は同じインスタンスの中だけ覚える（1 回の生成・表示で同じ問い合わせを繰り返さない）。
 */
final class ProgramPrescriptionResolver
{
    /** @var array<string, string|null> 利用者・基準リフト・日付 => 1RM */
    private array $oneRepMaxes = [];

    /**
     * @return array{
     *     target_load: float|null,
     *     load_unit: string|null,
     *     target_amount: float|null,
     *     amount_unit: string|null,
     *     target_blocks: int|null,
     *     rest_seconds: int|null,
     *     percent_of_reference: string|null,
     *     reference_missing: bool,
     *     rpe_target: string|null,
     *     is_test: bool,
     *     prescription_intent: string|null,
     *     prescription_note: string|null
     * }
     */
    public function resolve(User $user, ProgramStepItem $item, ?ProgramWeekItemPrescription $prescription, CarbonInterface $asOf): array
    {
        // 週別処方がなければ（null）、?? の右の基本の処方を使う。
        $percent = $prescription->percent_of_reference ?? $item->percent_of_reference;
        $fixedLoad = $prescription->fixed_load ?? $item->fixed_load;
        $sets = $prescription->sets ?? $item->sets;
        $reps = $prescription->reps ?? $item->reps;
        $rpe = $prescription->rpe_target ?? $item->rpe_target;

        $targetLoad = null;
        $loadUnit = $item->load_unit;
        $referenceMissing = false;

        if ($fixedLoad !== null) {
            $targetLoad = (float) $fixedLoad;
        } elseif ($percent !== null && $item->reference_lift !== null) {
            $oneRm = $this->oneRepMax($user, $item->reference_lift, $asOf);

            if ($oneRm !== null) {
                $targetLoad = LoadRounding::r125((float) $oneRm * (float) $percent);
                $loadUnit = $loadUnit ?? 'kg';
            } else {
                $referenceMissing = true;
            }
        }

        $targetAmount = $item->amount_value !== null ? (float) $item->amount_value : ($reps !== null ? (float) $reps : null);
        $amountUnit = $item->amount_unit ?? ($reps !== null ? 'reps' : null);

        return [
            'target_load' => $targetLoad,
            'load_unit' => $loadUnit,
            'target_amount' => $targetAmount,
            'amount_unit' => $amountUnit,
            'target_blocks' => $sets,
            'rest_seconds' => $item->rest_seconds,
            'percent_of_reference' => $percent,
            'reference_missing' => $referenceMissing,
            'rpe_target' => $rpe,
            'is_test' => (bool) ($prescription->is_test ?? false),
            'prescription_intent' => $prescription?->intent,
            'prescription_note' => $prescription?->note,
        ];
    }

    private function oneRepMax(User $user, string $referenceLift, CarbonInterface $asOf): ?string
    {
        $date = $asOf->format('Y-m-d');
        $key = "{$user->id}:{$referenceLift}:{$date}";

        if (! array_key_exists($key, $this->oneRepMaxes)) {
            $value = PersonalProfileEntry::currentFor($user, $referenceLift, Carbon::parse($date))?->value_numeric;
            $this->oneRepMaxes[$key] = $value === null ? null : (string) $value;
        }

        return $this->oneRepMaxes[$key];
    }
}
