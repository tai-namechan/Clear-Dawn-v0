<?php

namespace App\Services\PlanImport;

use App\Enums\DayAssignmentMode;
use App\Enums\DayPriorityTier;
use App\Enums\ProgramStatus;
use App\Enums\ProgramVersionStatus;
use App\Enums\ProgressionMode;
use App\Enums\RequiredLevel;
use App\Models\PlanImportReceipt;
use App\Models\Program;
use App\Models\ProgramStepItem;
use App\Models\ProgramVersion;
use App\Models\ProgramWeek;
use App\Models\RoutineItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 検証済みの計画ファイル（docs/product/plan-import.md）を、1 つのトランザクションでプログラムとして登録する。
 *
 * - 種目は、分類・記録の仕方まで同じ既存の実施項目があれば使い、なければ作る（PlanImportItemMatcher。名前だけでは結びつけない）。
 * - 同じ名前のプログラムがあるときは、新しい版にする（旧版と実行済みの記録は残す）か、別のプログラムとして足す。
 *   名前の一致は PlanImportNames で比べる（DB の照合順序に任せない）。
 * - プレビューの画面が見せていた登録先（targetFingerprint。画面が登録のときに送り返す）と今の登録先が違えば登録しない（R04）。
 * - 同じ下書き（token）からの登録は 1 回だけ。結果を plan_import_receipts に残し、やり直しでは最初の結果を返す（R05）。
 * - 登録は利用者ごとに 1 つずつ行う（利用者の行をロックする）。
 * - 実行済みの記録は書き換えない。
 */
final class ImportPlanService
{
    /** 同じ名前のプログラムがないとき・別のプログラムとして足すとき */
    public const MODE_NEW = 'new';

    /** 同じ名前のプログラムに新しい版を作る */
    public const MODE_VERSION = 'version';

    /** プレビューのあとで登録先が変わったとき */
    public const STALE_MESSAGE = 'プレビューのあとで、登録先（同じ名前のプログラム・その版・使う種目）が変わりました。いまの中身で表示し直したので、確かめてからもう一度「登録する」を押してください。';

    public function __construct(private readonly PlanImportItemMatcher $itemMatcher) {}

    /**
     * プレビューで見せる登録先。登録のときに同じかどうかを比べる（キーの順まで決めておく）。
     *
     * @param  array<mixed>  $plan  PlanImportValidator を通った JSON
     * @return array{existingProgramId: string|null, activeVersionId: string|null, separateName: string|null, items: array<string, string>}
     */
    public function targetSnapshot(User $user, array $plan): array
    {
        $existing = $this->existingProgram($user, $plan['program']['name']);
        $items = array_map(fn (RoutineItem $item): string => $item->id, $this->itemMatcher->match($user, $plan['items']));
        ksort($items);

        return [
            'existingProgramId' => $existing?->id,
            'activeVersionId' => $existing?->activeVersion()->value('id'),
            'separateName' => $existing === null ? null : $this->separateName($user, $plan['program']['name']),
            'items' => $items,
        ];
    }

    /**
     * 登録先の指紋。プレビューの画面に渡し、登録のときに送り返してもらう（同じ下書きを 2 つのタブで開いていても、押した画面が見ていた登録先と比べる）。
     *
     * @param  array<mixed>  $plan
     */
    public function targetFingerprint(User $user, array $plan): string
    {
        return hash('sha256', (string) json_encode($this->targetSnapshot($user, $plan)));
    }

    /**
     * @param  array<mixed>  $plan  PlanImportValidator を通った JSON
     * @param  self::MODE_*  $mode
     * @param  string  $token  下書きの token（同じ token からの登録は 1 回だけ）
     * @param  string  $expectedTarget  登録を押した画面が見ていた登録先の指紋（targetFingerprint）
     *
     * @throws ValidationException 登録先が変わった・同じ下書きを別の方法で登録済み・登録したプログラムが削除済み（何も登録しない）
     */
    public function handle(User $user, array $plan, string $mode, string $token, string $expectedTarget): PlanImportResult
    {
        return DB::transaction(function () use ($user, $plan, $mode, $token, $expectedTarget): PlanImportResult {
            // 利用者ごとに 1 つずつ処理する（版番号・「（2）」の名前・receipt がぶつからない）。
            User::query()->whereKey($user->id)->lockForUpdate()->value('id');

            $receipt = PlanImportReceipt::query()->where('user_id', $user->id)->where('token', $token)->first();

            if ($receipt !== null) {
                return $this->previousResult($receipt, $mode);
            }

            if (! hash_equals($this->targetFingerprint($user, $plan), $expectedTarget)) {
                throw ValidationException::withMessages(['token' => self::STALE_MESSAGE]);
            }

            $items = $this->ensureRoutineItems($user, $plan['items']);
            $existing = $this->existingProgram($user, $plan['program']['name']);

            if ($mode === self::MODE_VERSION && $existing !== null) {
                $program = $existing;
                $program->update([
                    'purpose' => $plan['program']['purpose'] ?? $program->purpose,
                    'design_philosophy' => $plan['program']['design_philosophy'] ?? $program->design_philosophy,
                    'status' => ProgramStatus::Active,
                ]);
                $previousNumber = (int) $program->versions()->max('version_number');
                $program->versions()
                    ->where('status', ProgramVersionStatus::Active)
                    ->update(['status' => ProgramVersionStatus::Superseded]);
            } else {
                $program = $user->programs()->create([
                    'name' => $existing === null ? $plan['program']['name'] : $this->separateName($user, $plan['program']['name']),
                    'purpose' => $plan['program']['purpose'] ?? null,
                    'design_philosophy' => $plan['program']['design_philosophy'] ?? null,
                    'status' => ProgramStatus::Active,
                ]);
                $previousNumber = 0;
            }

            /** @var ProgramVersion $version */
            $version = $program->versions()->create([
                'version_number' => $previousNumber + 1,
                'status' => ProgramVersionStatus::Active,
                'starts_on' => $plan['schedule']['starts_on'],
                'ends_on' => $plan['schedule']['ends_on'],
                'change_summary' => 'ファイルから取り込み',
                'approved_at' => now(),
            ]);

            $weeks = $this->createPhasesAndWeeks($version, $plan);
            $stepItemIds = $this->createDays($version, $plan, $items);
            $this->createWeekPrescriptions($weeks, $plan['week_prescriptions'] ?? [], $stepItemIds);
            $this->createConstraints($version, $plan['constraints'] ?? []);

            PlanImportReceipt::query()->create([
                'user_id' => $user->id,
                'token' => $token,
                'mode' => $mode,
                'program_id' => $program->id,
                'program_version_id' => $version->id,
            ]);

            return new PlanImportResult($program, alreadyImported: false);
        });
    }

    /**
     * 登録済みの下書きを、別の登録方法で送り直されたら止める（黙って最初の結果を返さない）。
     *
     * @param  self::MODE_*  $mode
     *
     * @throws ValidationException
     */
    public static function assertSameMode(PlanImportReceipt $receipt, string $mode): void
    {
        if ($receipt->mode === $mode) {
            return;
        }

        $done = $receipt->mode === self::MODE_VERSION ? '新しい版として' : '別のプログラムとして';

        throw ValidationException::withMessages([
            'token' => "この下書きは、すでに{$done}取り込んであります。別の方法で取り込むときは、もう一度読み込んでください。",
        ]);
    }

    /**
     * 同じ下書きをもう一度送られたとき（二重クリック・やり直し）。新しく作らずに最初の結果を返す。
     *
     * @param  self::MODE_*  $mode
     */
    private function previousResult(PlanImportReceipt $receipt, string $mode): PlanImportResult
    {
        self::assertSameMode($receipt, $mode);

        $program = $receipt->program;

        if ($program === null) {
            throw ValidationException::withMessages([
                'token' => 'この下書きで取り込んだプログラムは、削除されています。もう一度取り込むときは、読み込み直してください。',
            ]);
        }

        return new PlanImportResult($program, alreadyImported: true);
    }

    /**
     * 利用者の中で、同じ名前のプログラム（いちばん新しいもの）。
     */
    public function existingProgram(User $user, string $name): ?Program
    {
        $normalized = PlanImportNames::normalize($name);

        // 全部の列を読む（新しい版にするとき、ファイルにない目的・考え方を今の値のまま残すため）。
        return $user->programs()
            ->latest()
            ->get()
            ->first(fn (Program $program): bool => PlanImportNames::normalize($program->name) === $normalized);
    }

    /**
     * 「別のプログラムとして追加」したときの名前（同じ名前があるとき「（2）」「（3）」… を付ける）。
     */
    public function separateName(User $user, string $name): string
    {
        $taken = $user->programs()
            ->pluck('name')
            ->map(fn (string $existing): string => PlanImportNames::normalize($existing))
            ->flip();

        for ($number = 2; ; $number++) {
            $candidate = PlanImportNames::withSuffix($name, $number);

            if (! $taken->has(PlanImportNames::normalize($candidate))) {
                return $candidate;
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $fileItems
     * @return array<string, RoutineItem> key => 種目
     */
    private function ensureRoutineItems(User $user, array $fileItems): array
    {
        $items = $this->itemMatcher->match($user, $fileItems);

        foreach ($fileItems as $fileItem) {
            if (isset($items[$fileItem['key']])) {
                continue;
            }

            $items[$fileItem['key']] = RoutineItem::query()->create([
                'user_id' => $user->id,
                'name' => trim($fileItem['name']),
                'category' => $fileItem['category'],
                'tracking_type' => $fileItem['tracking'],
                'is_active' => true,
            ]);
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<int, ProgramWeek> 週番号 => 週
     */
    private function createPhasesAndWeeks(ProgramVersion $version, array $plan): array
    {
        $phaseIdByWeek = [];

        foreach ($plan['phases'] as $index => $phase) {
            $created = $version->phases()->create([
                'name' => $phase['name'],
                'intent' => $phase['intent'],
                'sort_order' => $index + 1,
                'progression_conditions' => $phase['progression_conditions'] ?? null,
            ]);

            foreach ($phase['weeks'] as $weekNumber) {
                $phaseIdByWeek[$weekNumber] = $created->id;
            }
        }

        $weeks = [];

        foreach ($plan['weeks'] as $week) {
            $weeks[$week['number']] = $version->weeks()->create([
                'program_phase_id' => $phaseIdByWeek[$week['number']],
                'week_number' => $week['number'],
                'starts_on' => $version->starts_on->addWeeks($week['number'] - 1),
                'intent' => $week['intent'] ?? null,
            ]);
        }

        return $weeks;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, RoutineItem>  $items
     * @return array<string, string> ref => program_step_items.id
     */
    private function createDays(ProgramVersion $version, array $plan, array $items): array
    {
        $refsWithWeekly = array_column($plan['week_prescriptions'] ?? [], 'ref');
        $stepItemIds = [];

        foreach ($plan['days'] as $dayIndex => $day) {
            $assignment = DayAssignmentMode::from($day['assignment']);

            $template = $version->dayTemplates()->create([
                'code' => $day['code'],
                'name' => $day['name'],
                'priority_tier' => $day['priority'] ?? DayPriorityTier::Keep->value,
                'assignment_mode' => $assignment,
                'fixed_weekday' => $assignment === DayAssignmentMode::WeekdayFixed ? $day['weekday'] : null,
                'estimated_minutes_min' => $day['minutes'][0] ?? null,
                'estimated_minutes_max' => $day['minutes'][1] ?? null,
                'is_optional' => $day['optional'] ?? false,
                'is_active' => true,
                'sort_order' => $dayIndex + 1,
                'note' => $day['note'] ?? null,
            ]);

            $optionIds = [];

            if (isset($day['choice'])) {
                $group = $template->choiceGroup()->create([
                    'name' => $day['choice']['name'],
                    'selection_hint' => $day['choice']['hint'] ?? null,
                ]);

                foreach ($day['choice']['options'] as $optionIndex => $option) {
                    $optionIds[$option['key']] = $group->options()->create([
                        'label' => $option['label'],
                        'description' => $option['description'] ?? null,
                        'estimated_minutes' => $option['minutes'] ?? null,
                        'sort_order' => $optionIndex + 1,
                    ])->id;
                }
            }

            foreach ($day['steps'] as $stepIndex => $step) {
                $createdStep = $template->steps()->create([
                    'program_choice_option_id' => isset($step['option']) ? $optionIds[$step['option']] : null,
                    'name' => $step['name'],
                    'step_kind' => $step['kind'],
                    'sort_order' => $stepIndex + 1,
                    'required_level' => $step['required'] ?? RequiredLevel::Required->value,
                    'purpose' => $step['purpose'] ?? null,
                    'estimated_minutes' => $step['minutes'] ?? null,
                    'start_condition' => $step['start_condition'] ?? null,
                    'completion_condition' => $step['completion_condition'] ?? null,
                    'abort_condition' => $step['abort_condition'] ?? null,
                    'note' => $step['note'] ?? null,
                ]);

                foreach ($step['items'] as $itemIndex => $item) {
                    $hasWeekly = isset($item['ref']) && in_array($item['ref'], $refsWithWeekly, true);

                    $stepItem = $createdStep->items()->create([
                        'routine_item_id' => $items[$item['item']]->id,
                        'sort_order' => $itemIndex + 1,
                        'sets' => $item['sets'] ?? null,
                        'reps' => $item['reps'] ?? null,
                        'amount_value' => $item['amount']['value'] ?? null,
                        'amount_unit' => isset($item['amount']['unit']) ? trim($item['amount']['unit']) : null,
                        'fixed_load' => $item['load']['value'] ?? null,
                        'load_unit' => isset($item['load']['unit']) ? trim($item['load']['unit']) : null,
                        'percent_of_reference' => $item['percent_of_reference'] ?? null,
                        'reference_lift' => $item['reference_lift'] ?? null,
                        'rpe_target' => $item['rpe'] ?? null,
                        'rest_seconds' => $item['rest_seconds'] ?? null,
                        'side' => $item['side'] ?? null,
                        'tempo' => $item['tempo'] ?? null,
                        'cues' => $item['cues'] ?? null,
                        'required_level' => $item['required'] ?? RequiredLevel::Recommended->value,
                        'progression_mode' => $item['progression']
                            ?? ($hasWeekly ? ProgressionMode::Weekly->value : ProgressionMode::Fixed->value),
                        'alternates' => $item['alternates'] ?? null,
                        'completion_condition' => $item['completion_condition'] ?? null,
                        'abort_condition' => $item['abort_condition'] ?? null,
                        'note' => $item['note'] ?? null,
                    ]);

                    if (isset($item['ref'])) {
                        $stepItemIds[$item['ref']] = $stepItem->id;
                    }
                }
            }
        }

        return $stepItemIds;
    }

    /**
     * @param  array<int, ProgramWeek>  $weeks
     * @param  list<array<string, mixed>>  $prescriptions
     * @param  array<string, string>  $stepItemIds
     */
    private function createWeekPrescriptions(array $weeks, array $prescriptions, array $stepItemIds): void
    {
        $unitsSet = [];

        foreach ($prescriptions as $prescription) {
            // 単位は種目の処方に 1 つだけ持つ（週別処方の行には単位の列がない）。同じ ref の単位が 1 つにそろっていることは
            // PlanImportValidator で確かめてあるので、基本の処方に単位がなければ週の単位を入れる。
            $unit = isset($prescription['load_unit']) ? trim($prescription['load_unit']) : null;

            if ($unit !== null && ! isset($unitsSet[$prescription['ref']])) {
                ProgramStepItem::query()
                    ->whereKey($stepItemIds[$prescription['ref']])
                    ->whereNull('load_unit')
                    ->update(['load_unit' => $unit]);
                $unitsSet[$prescription['ref']] = true;
            }

            $weeks[$prescription['week']]->itemPrescriptions()->create([
                'program_step_item_id' => $stepItemIds[$prescription['ref']],
                'percent_of_reference' => $prescription['percent_of_reference'] ?? null,
                'fixed_load' => $prescription['fixed_load'] ?? null,
                'sets' => $prescription['sets'] ?? null,
                'reps' => $prescription['reps'] ?? null,
                'rpe_target' => $prescription['rpe'] ?? null,
                'is_test' => $prescription['is_test'] ?? false,
                'intent' => $prescription['intent'] ?? null,
                'note' => $prescription['note'] ?? null,
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $constraints
     */
    private function createConstraints(ProgramVersion $version, array $constraints): void
    {
        foreach ($constraints as $index => $constraint) {
            $version->constraints()->create([
                'key' => $constraint['key'],
                'kind' => $constraint['kind'] ?? 'program_rule',
                'description' => $constraint['description'],
                'params' => $constraint['params'] ?? null,
                'sort_order' => $index + 1,
            ]);
        }
    }
}
