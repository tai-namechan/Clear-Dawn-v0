<?php

namespace App\Services\PlanImport;

use App\Enums\DayAssignmentMode;
use App\Enums\DayPriorityTier;
use App\Enums\PhaseIntent;
use App\Enums\ProgramStepKind;
use App\Enums\ProgressionMode;
use App\Enums\RequiredLevel;
use App\Enums\RoutineItemCategory;
use App\Enums\TrackingType;
use App\Models\PersonalProfileEntry;
use BackedEnum;
use Carbon\CarbonImmutable;

/**
 * 取り込む計画ファイル（docs/product/plan-import.md）を検証する。
 *
 * 全部を検証してエラーを集め、1 つでもあれば登録しない。エラーは「どこの・何が」を日本語で返す
 * （例: `days[2].steps[0].items[1].item: "scal" という種目は items にありません`）。
 */
final class PlanImportValidator
{
    public const FORMAT = 'clear-dawn-plan';

    /** @var list<int> 読める版番号 */
    public const SUPPORTED_VERSIONS = [1];

    public const MAX_WEEKS = 52;

    public const MAX_DAYS = 30;

    public const MAX_STEPS_PER_DAY = 40;

    public const MAX_ITEMS_PER_STEP = 30;

    public const MAX_LIBRARY_ITEMS = 500;

    public const MAX_WEEK_PRESCRIPTIONS = 3000;

    /** 文字列の上限。DB の列に合わせる（string 列は 255、text 列は読める量に抑えて 2000）。 */
    private const SHORT_TEXT = 255;

    private const LONG_TEXT = 2000;

    /** 量・重量の上限。DB の decimal(8,2) に入る値に合わせる。 */
    private const MAX_DECIMAL_VALUE = 999999.99;

    /** 1 つのプレビューで返すエラーの上限（読める量に抑える）。 */
    public const MAX_ERRORS = 50;

    /** @var list<string> 基準リフト（個人の 1RM は personal_profile_entries に持つ） */
    public const REFERENCE_LIFTS = [
        PersonalProfileEntry::KEY_ONE_RM_BENCH,
        PersonalProfileEntry::KEY_ONE_RM_SQUAT,
        PersonalProfileEntry::KEY_ONE_RM_DEADLIFT,
    ];

    /** 1 つのプレビューで返す「知らない項目」の上限 */
    public const MAX_WARNINGS = 50;

    /**
     * この形式（v1）で読む項目。ここにない項目は保存されないので、警告として一覧にする（docs/product/plan-import.md「検証」）。
     * constraints[].params の中身は自由な補足なので見ない。
     *
     * @var array<string, list<string>>
     */
    private const KNOWN_KEYS = [
        'root' => ['format', 'version', 'program', 'schedule', 'items', 'phases', 'weeks', 'days', 'week_prescriptions', 'constraints'],
        'program' => ['name', 'purpose', 'design_philosophy'],
        'schedule' => ['starts_on', 'ends_on'],
        'item' => ['key', 'name', 'category', 'tracking'],
        'week' => ['number', 'intent'],
        'phase' => ['name', 'intent', 'weeks', 'progression_conditions'],
        'day' => ['code', 'name', 'assignment', 'weekday', 'priority', 'optional', 'note', 'minutes', 'choice', 'steps'],
        'choice' => ['name', 'hint', 'options'],
        'option' => ['key', 'label', 'description', 'minutes'],
        'step' => ['name', 'kind', 'required', 'minutes', 'purpose', 'note', 'start_condition', 'completion_condition', 'abort_condition', 'option', 'items'],
        'stepItem' => [
            'item', 'ref', 'sets', 'reps', 'amount', 'load', 'percent_of_reference', 'reference_lift', 'rpe', 'rest_seconds',
            'side', 'tempo', 'cues', 'note', 'required', 'progression', 'alternates', 'completion_condition', 'abort_condition',
        ],
        'quantity' => ['value', 'unit'],
        'weekPrescription' => ['week', 'ref', 'fixed_load', 'load_unit', 'percent_of_reference', 'sets', 'reps', 'rpe', 'is_test', 'intent', 'note'],
        'constraint' => ['key', 'description', 'kind', 'params'],
    ];

    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var array<string, string> ref => 重量の単位（最初に書かれたもの） */
    private array $loadUnitByRef = [];

    /**
     * @return list<string> エラー（なければ空）
     */
    public function validate(mixed $data): array
    {
        $this->errors = [];
        $this->warnings = [];
        $this->loadUnitByRef = [];

        if (! $this->isObject($data)) {
            return ['ファイルの中身が JSON のオブジェクト（{ … }）ではありません'];
        }

        $this->checkKnownKeys($data, 'root', '');

        if (($data['format'] ?? null) !== self::FORMAT) {
            $this->error('format', '"'.self::FORMAT.'" と書いてください');
        }

        if (! in_array($data['version'] ?? null, self::SUPPORTED_VERSIONS, true)) {
            $this->error('version', '読める版は '.implode(', ', self::SUPPORTED_VERSIONS).' です');
        }

        $this->validateProgram($data['program'] ?? null);
        $period = $this->validateSchedule($data['schedule'] ?? null);
        $itemKeys = $this->validateItems($data['items'] ?? null);
        $weekCount = $this->validateWeeks($data['weeks'] ?? null, $period);
        $this->validatePhases($data['phases'] ?? null, $weekCount);
        $refs = $this->validateDays($data['days'] ?? null, $itemKeys);
        $this->validateWeekPrescriptions($data['week_prescriptions'] ?? [], $weekCount, $refs);
        $this->validateConstraints($data['constraints'] ?? []);

        return array_slice($this->errors, 0, self::MAX_ERRORS);
    }

    /**
     * 直前の validate() で見つけた、保存されない（この形式にない）項目。登録は止めないが、利用者の確認が要る。
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        return array_slice($this->warnings, 0, self::MAX_WARNINGS);
    }

    private function validateProgram(mixed $program): void
    {
        if (! $this->isObject($program)) {
            $this->error('program', 'プログラムの名前などをオブジェクトで書いてください');

            return;
        }

        $this->checkKnownKeys($program, 'program', 'program');
        $this->requiredString($program, 'name', 'program', self::SHORT_TEXT);
        $this->optionalString($program, 'purpose', 'program', self::LONG_TEXT);
        $this->optionalString($program, 'design_philosophy', 'program', self::LONG_TEXT);
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}|null
     */
    private function validateSchedule(mixed $schedule): ?array
    {
        if (! $this->isObject($schedule)) {
            $this->error('schedule', 'starts_on と ends_on をオブジェクトで書いてください');

            return null;
        }

        $this->checkKnownKeys($schedule, 'schedule', 'schedule');
        $startsOn = $this->date($schedule, 'starts_on', 'schedule');
        $endsOn = $this->date($schedule, 'ends_on', 'schedule');

        if ($startsOn === null || $endsOn === null) {
            return null;
        }

        if ($endsOn->lt($startsOn)) {
            $this->error('schedule.ends_on', '開始日（starts_on）以降の日付にしてください');

            return null;
        }

        return [$startsOn, $endsOn];
    }

    /**
     * @return list<string> 種目の key
     */
    private function validateItems(mixed $items): array
    {
        if (! $this->isNonEmptyList($items)) {
            $this->error('items', '種目を 1 つ以上、配列で書いてください');

            return [];
        }

        if (count($items) > self::MAX_LIBRARY_ITEMS) {
            $this->error('items', '種目は '.self::MAX_LIBRARY_ITEMS.' 個までです');
        }

        $keys = [];
        $seenKeys = [];
        $seenNames = [];

        foreach ($items as $index => $item) {
            $path = "items[{$index}]";

            if (! $this->isObject($item)) {
                $this->error($path, 'オブジェクトで書いてください');

                continue;
            }

            $this->checkKnownKeys($item, 'item', $path);
            $key = $this->key($item, 'key', $path);

            if ($key !== null) {
                $this->checkUnique($seenKeys, $key, "{$path}.key");
                $keys[] = $key;
            }

            $name = $this->requiredString($item, 'name', $path, self::SHORT_TEXT);

            if ($name !== null) {
                // 同じ種目を 2 つの key で書くと、どちらを既存の種目と結びつけるか決められない（R12）。
                $normalized = PlanImportNames::normalize($name);

                if (array_key_exists($normalized, $seenNames)) {
                    $this->error("{$path}.name", "\"{$name}\" は {$seenNames[$normalized]} と同じ名前です。1 つの種目にまとめるか、名前を変えてください");
                } else {
                    $seenNames[$normalized] = "items[{$index}]";
                }
            }

            $this->requiredEnum($item, 'category', $path, RoutineItemCategory::class);
            $this->requiredEnum($item, 'tracking', $path, TrackingType::class);
        }

        return $keys;
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}|null  $period
     * @return int 週の数（読めなければ 0）
     */
    private function validateWeeks(mixed $weeks, ?array $period): int
    {
        if (! $this->isNonEmptyList($weeks)) {
            $this->error('weeks', '週を 1 つ以上、配列で書いてください');

            return 0;
        }

        if (count($weeks) > self::MAX_WEEKS) {
            $this->error('weeks', '週は '.self::MAX_WEEKS.' 週までです');

            return 0;
        }

        foreach ($weeks as $index => $week) {
            $path = "weeks[{$index}]";

            if (! $this->isObject($week)) {
                $this->error($path, 'オブジェクトで書いてください');

                continue;
            }

            $this->checkKnownKeys($week, 'week', $path);

            if (($week['number'] ?? null) !== $index + 1) {
                $this->error("{$path}.number", ($index + 1).' にしてください（週は 1 から順に並べます）');
            }

            $this->optionalString($week, 'intent', $path, self::SHORT_TEXT);
        }

        if ($period !== null) {
            [$startsOn, $endsOn] = $period;
            $lastWeekStartsOn = $startsOn->addWeeks(count($weeks) - 1);

            if ($lastWeekStartsOn->gt($endsOn)) {
                $this->error('weeks', count($weeks).' 週目の開始日（'.$lastWeekStartsOn->toDateString().'）が期間の終わり（schedule.ends_on）を過ぎています');
            }
        }

        return count($weeks);
    }

    private function validatePhases(mixed $phases, int $weekCount): void
    {
        if (! $this->isNonEmptyList($phases)) {
            $this->error('phases', 'フェーズを 1 つ以上、配列で書いてください');

            return;
        }

        $covered = [];

        foreach ($phases as $index => $phase) {
            $path = "phases[{$index}]";

            if (! $this->isObject($phase)) {
                $this->error($path, 'オブジェクトで書いてください');

                continue;
            }

            $this->checkKnownKeys($phase, 'phase', $path);
            $this->requiredString($phase, 'name', $path, self::SHORT_TEXT);
            $this->requiredEnum($phase, 'intent', $path, PhaseIntent::class);
            $this->optionalString($phase, 'progression_conditions', $path, self::LONG_TEXT);

            $phaseWeeks = $phase['weeks'] ?? null;

            if (! $this->isNonEmptyList($phaseWeeks)) {
                $this->error("{$path}.weeks", '含む週の番号を配列で書いてください');

                continue;
            }

            foreach ($phaseWeeks as $weekNumber) {
                if (! is_int($weekNumber) || ($weekCount > 0 && ($weekNumber < 1 || $weekNumber > $weekCount))) {
                    $this->error("{$path}.weeks", '週の番号は 1〜'.$weekCount.' の整数です');

                    continue;
                }

                if (in_array($weekNumber, $covered, true)) {
                    $this->error("{$path}.weeks", "{$weekNumber} 週目がほかのフェーズと重なっています");
                }

                $covered[] = $weekNumber;
            }
        }

        if ($weekCount > 0) {
            $missing = array_values(array_diff(range(1, $weekCount), $covered));

            if ($missing !== []) {
                $this->error('phases', implode('・', $missing).' 週目がどのフェーズにも入っていません');
            }
        }
    }

    /**
     * @param  list<string>  $itemKeys
     * @return array<string, bool> 週別処方から指せる ref => その種目に基準リフト（reference_lift）があるか
     */
    private function validateDays(mixed $days, array $itemKeys): array
    {
        if (! $this->isNonEmptyList($days)) {
            $this->error('days', 'DAY を 1 つ以上、配列で書いてください');

            return [];
        }

        if (count($days) > self::MAX_DAYS) {
            $this->error('days', 'DAY は '.self::MAX_DAYS.' 個までです');
        }

        $codes = [];
        $refs = [];
        $seenRefs = [];

        foreach ($days as $dayIndex => $day) {
            $path = "days[{$dayIndex}]";

            if (! $this->isObject($day)) {
                $this->error($path, 'オブジェクトで書いてください');

                continue;
            }

            $this->checkKnownKeys($day, 'day', $path);
            $code = $this->requiredString($day, 'code', $path, 20);

            if ($code !== null) {
                $this->checkUnique($codes, $code, "{$path}.code");
            }

            $this->requiredString($day, 'name', $path, self::SHORT_TEXT);
            $assignment = $this->requiredEnum($day, 'assignment', $path, DayAssignmentMode::class);

            if ($assignment === DayAssignmentMode::WeekdayFixed->value) {
                $weekday = $day['weekday'] ?? null;

                if (! is_int($weekday) || $weekday < 1 || $weekday > 7) {
                    $this->error("{$path}.weekday", '曜日固定の DAY は、曜日を 1（月）〜7（日）で書いてください');
                }
            }

            $this->optionalEnum($day, 'priority', $path, DayPriorityTier::class);
            $this->optionalBool($day, 'optional', $path);
            $this->optionalString($day, 'note', $path, self::LONG_TEXT);

            if (array_key_exists('minutes', $day)) {
                $minutes = $day['minutes'];

                if (! is_array($minutes) || ! array_is_list($minutes) || count($minutes) !== 2
                    || ! is_int($minutes[0]) || ! is_int($minutes[1]) || $minutes[0] < 0 || $minutes[0] > $minutes[1]) {
                    $this->error("{$path}.minutes", '[最短, 最長] の分を整数で書いてください（最短 ≤ 最長）');
                }
            }

            $optionKeys = $this->validateChoice($day['choice'] ?? null, "{$path}.choice");
            $refs = [...$refs, ...$this->validateSteps($day['steps'] ?? null, $path, $itemKeys, $optionKeys, $seenRefs)];
        }

        return $refs;
    }

    /**
     * @return list<string> 選択肢の key
     */
    private function validateChoice(mixed $choice, string $path): array
    {
        if ($choice === null) {
            return [];
        }

        if (! $this->isObject($choice)) {
            $this->error($path, 'オブジェクトで書いてください');

            return [];
        }

        $this->checkKnownKeys($choice, 'choice', $path);
        $this->requiredString($choice, 'name', $path, self::SHORT_TEXT);
        $this->optionalString($choice, 'hint', $path, self::LONG_TEXT);

        $options = $choice['options'] ?? null;

        if (! $this->isNonEmptyList($options)) {
            $this->error("{$path}.options", '選択肢を 1 つ以上、配列で書いてください');

            return [];
        }

        $keys = [];
        $seenKeys = [];

        foreach ($options as $index => $option) {
            $optionPath = "{$path}.options[{$index}]";

            if (! $this->isObject($option)) {
                $this->error($optionPath, 'オブジェクトで書いてください');

                continue;
            }

            $this->checkKnownKeys($option, 'option', $optionPath);
            $key = $this->key($option, 'key', $optionPath);

            if ($key !== null) {
                $this->checkUnique($seenKeys, $key, "{$optionPath}.key");
                $keys[] = $key;
            }

            $this->requiredString($option, 'label', $optionPath, self::SHORT_TEXT);
            $this->optionalString($option, 'description', $optionPath, self::LONG_TEXT);
            $this->optionalInt($option, 'minutes', $optionPath, 0, 1440);
        }

        return $keys;
    }

    /**
     * @param  list<string>  $itemKeys
     * @param  list<string>  $optionKeys
     * @param  array<string, string>  $seenRefs  これまでに使った ref（大文字小文字をそろえた値 => 元の値）。この DAY の分を足す
     * @return array<string, bool> この DAY で増えた ref => その種目に基準リフトがあるか
     */
    private function validateSteps(mixed $steps, string $dayPath, array $itemKeys, array $optionKeys, array &$seenRefs): array
    {
        $path = "{$dayPath}.steps";

        if (! $this->isNonEmptyList($steps)) {
            $this->error($path, 'STEP を 1 つ以上、配列で書いてください');

            return [];
        }

        if (count($steps) > self::MAX_STEPS_PER_DAY) {
            $this->error($path, '1 つの DAY の STEP は '.self::MAX_STEPS_PER_DAY.' 個までです');
        }

        $refs = [];

        foreach ($steps as $stepIndex => $step) {
            $stepPath = "{$path}[{$stepIndex}]";

            if (! $this->isObject($step)) {
                $this->error($stepPath, 'オブジェクトで書いてください');

                continue;
            }

            $this->checkKnownKeys($step, 'step', $stepPath);
            $this->requiredString($step, 'name', $stepPath, self::SHORT_TEXT);
            $this->requiredEnum($step, 'kind', $stepPath, ProgramStepKind::class);
            $this->optionalEnum($step, 'required', $stepPath, RequiredLevel::class);
            $this->optionalInt($step, 'minutes', $stepPath, 0, 1440);

            $this->optionalString($step, 'purpose', $stepPath, self::SHORT_TEXT);

            foreach (['note', 'start_condition', 'completion_condition', 'abort_condition'] as $field) {
                $this->optionalString($step, $field, $stepPath, self::LONG_TEXT);
            }

            if (array_key_exists('option', $step) && ! in_array($step['option'], $optionKeys, true)) {
                $this->error("{$stepPath}.option", '"'.$this->describe($step['option']).'" という選択肢はこの DAY の choice.options にありません');
            }

            $items = $step['items'] ?? null;

            if (! $this->isNonEmptyList($items)) {
                $this->error("{$stepPath}.items", '種目を 1 つ以上、配列で書いてください');

                continue;
            }

            if (count($items) > self::MAX_ITEMS_PER_STEP) {
                $this->error("{$stepPath}.items", '1 つの STEP の種目は '.self::MAX_ITEMS_PER_STEP.' 個までです');
            }

            foreach ($items as $itemIndex => $item) {
                $itemPath = "{$stepPath}.items[{$itemIndex}]";

                if (! $this->isObject($item)) {
                    $this->error($itemPath, 'オブジェクトで書いてください');

                    continue;
                }

                $this->checkKnownKeys($item, 'stepItem', $itemPath);
                $itemKey = $item['item'] ?? null;

                if (! is_string($itemKey) || ! in_array($itemKey, $itemKeys, true)) {
                    $this->error("{$itemPath}.item", '"'.$this->describe($itemKey).'" という種目は items にありません');
                }

                $ref = null;

                if (array_key_exists('ref', $item)) {
                    $ref = $this->key($item, 'ref', $itemPath);

                    if ($ref !== null) {
                        $this->checkUnique($seenRefs, $ref, "{$itemPath}.ref");
                        $refs[$ref] = array_key_exists('reference_lift', $item);
                    }
                }

                $this->validatePrescription($item, $itemPath);

                // 週別処方の単位と比べるため、基本の重量の単位を覚えておく（R03）。
                if ($ref !== null && $this->isObject($item['load'] ?? null) && is_string($item['load']['unit'] ?? null) && trim($item['load']['unit']) !== '') {
                    $this->loadUnitByRef[$ref] = trim($item['load']['unit']);
                }
            }
        }

        return $refs;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function validatePrescription(array $item, string $path): void
    {
        $this->optionalInt($item, 'sets', $path, 0, 100);
        $this->optionalInt($item, 'reps', $path, 0, 1000);
        $this->optionalInt($item, 'rest_seconds', $path, 0, 3600);
        $this->optionalNumber($item, 'rpe', $path, 0, 10, 1);
        $this->optionalNumber($item, 'percent_of_reference', $path, 0, 2, 4);
        $this->optionalEnum($item, 'required', $path, RequiredLevel::class);
        $this->optionalEnum($item, 'progression', $path, ProgressionMode::class);

        foreach (['side', 'tempo'] as $field) {
            $this->optionalString($item, $field, $path, 50);
        }

        $this->optionalString($item, 'note', $path, self::SHORT_TEXT);

        foreach (['cues', 'completion_condition', 'abort_condition'] as $field) {
            $this->optionalString($item, $field, $path, self::LONG_TEXT);
        }

        foreach (['amount', 'load'] as $field) {
            if (! array_key_exists($field, $item)) {
                continue;
            }

            $value = $item[$field];

            if (! $this->isObject($value) || ! $this->isNumber($value['value'] ?? null) || ! is_string($value['unit'] ?? null) || mb_strlen($value['unit']) > 20) {
                $this->error("{$path}.{$field}", '{ "value": 数値, "unit": "単位" } の形で書いてください');

                continue;
            }

            $this->checkKnownKeys($value, 'quantity', "{$path}.{$field}");

            if (trim($value['unit']) === '') {
                $this->error("{$path}.{$field}.unit", '単位を書いてください（例: kg・bpm・分）');
            }

            $this->optionalNumber($value, 'value', "{$path}.{$field}", 0, self::MAX_DECIMAL_VALUE, 2);
        }

        if (array_key_exists('reference_lift', $item) && ! in_array($item['reference_lift'], self::REFERENCE_LIFTS, true)) {
            $this->error("{$path}.reference_lift", implode(' / ', self::REFERENCE_LIFTS).' のどれかにしてください');
        }

        if (array_key_exists('percent_of_reference', $item) && ! array_key_exists('reference_lift', $item)) {
            $this->error("{$path}.reference_lift", 'percent_of_reference を使うときは、基準リフト（reference_lift）も書いてください');
        }

        if (array_key_exists('alternates', $item)) {
            $alternates = $item['alternates'];

            if (! is_array($alternates) || ! array_is_list($alternates) || array_filter($alternates, fn (mixed $value): bool => ! is_string($value)) !== []) {
                $this->error("{$path}.alternates", '代替種目の名前を文字列の配列で書いてください');
            }
        }
    }

    /**
     * @param  array<string, bool>  $refs  ref => その種目に基準リフトがあるか
     */
    private function validateWeekPrescriptions(mixed $prescriptions, int $weekCount, array $refs): void
    {
        if (! is_array($prescriptions) || ! array_is_list($prescriptions)) {
            $this->error('week_prescriptions', '配列で書いてください');

            return;
        }

        if (count($prescriptions) > self::MAX_WEEK_PRESCRIPTIONS) {
            $this->error('week_prescriptions', '週別処方は '.self::MAX_WEEK_PRESCRIPTIONS.' 件までです');

            return;
        }

        $seen = [];

        foreach ($prescriptions as $index => $prescription) {
            $path = "week_prescriptions[{$index}]";

            if (! $this->isObject($prescription)) {
                $this->error($path, 'オブジェクトで書いてください');

                continue;
            }

            $this->checkKnownKeys($prescription, 'weekPrescription', $path);
            $week = $prescription['week'] ?? null;
            $ref = $prescription['ref'] ?? null;

            if (! is_int($week) || $week < 1 || ($weekCount > 0 && $week > $weekCount)) {
                $this->error("{$path}.week", '週の番号は 1〜'.$weekCount.' の整数です');
            }

            if (! is_string($ref) || ! array_key_exists($ref, $refs)) {
                $this->error("{$path}.ref", '"'.$this->describe($ref).'" という ref は days の種目にありません');
            } elseif (array_key_exists('percent_of_reference', $prescription) && $prescription['percent_of_reference'] !== null && ! $refs[$ref]) {
                // 重量は「基準リフトの 1RM × 比」で出すので、比だけでは重量が決まらない。
                $this->error("{$path}.percent_of_reference", "\"{$ref}\" の種目に基準リフト（reference_lift）がないため、比では重量を決められません");
            }

            if (is_int($week) && is_string($ref)) {
                $pair = "{$week}:{$ref}";

                if (in_array($pair, $seen, true)) {
                    $this->error($path, "{$week} 週目の \"{$ref}\" が重複しています");
                }
                $seen[] = $pair;
            }

            $this->optionalNumber($prescription, 'fixed_load', $path, 0, self::MAX_DECIMAL_VALUE, 2);
            $this->optionalString($prescription, 'load_unit', $path, 20);
            $this->checkLoadUnit($prescription, $path, is_string($ref) && array_key_exists($ref, $refs) ? $ref : null);
            $this->optionalNumber($prescription, 'percent_of_reference', $path, 0, 2, 4);
            $this->optionalInt($prescription, 'sets', $path, 0, 100);
            $this->optionalInt($prescription, 'reps', $path, 0, 1000);
            $this->optionalNumber($prescription, 'rpe', $path, 0, 10, 1);
            $this->optionalBool($prescription, 'is_test', $path);
            $this->optionalString($prescription, 'intent', $path, self::SHORT_TEXT);
            $this->optionalString($prescription, 'note', $path, self::SHORT_TEXT);
        }
    }

    private function validateConstraints(mixed $constraints): void
    {
        if (! is_array($constraints) || ! array_is_list($constraints)) {
            $this->error('constraints', '配列で書いてください');

            return;
        }

        $keys = [];

        foreach ($constraints as $index => $constraint) {
            $path = "constraints[{$index}]";

            if (! $this->isObject($constraint)) {
                $this->error($path, 'オブジェクトで書いてください');

                continue;
            }

            $this->checkKnownKeys($constraint, 'constraint', $path);
            $key = $this->requiredString($constraint, 'key', $path, 50);

            if ($key !== null) {
                $this->checkUnique($keys, $key, "{$path}.key");
            }

            $this->requiredString($constraint, 'description', $path, self::LONG_TEXT);
            $this->optionalString($constraint, 'kind', $path, 50);

            if (array_key_exists('params', $constraint) && ! $this->isObject($constraint['params'])) {
                $this->error("{$path}.params", 'オブジェクトで書いてください');
            }
        }
    }

    /**
     * 週別処方の単位を、同じ ref の単位（基本の load.unit か、先に書かれた週の load_unit）と比べる（R03）。
     * 週別処方の行には単位の列がないので、混ぜると 2 つ目以降の単位が失われる。
     *
     * @param  array<string, mixed>  $prescription
     */
    private function checkLoadUnit(array $prescription, string $path, ?string $ref): void
    {
        $unit = $prescription['load_unit'] ?? null;

        if (! is_string($unit)) {
            return;
        }

        if (trim($unit) === '') {
            $this->error("{$path}.load_unit", '単位を書いてください（例: kg・bpm）。単位がなければ load_unit を書かないでください');

            return;
        }

        if ($ref === null) {
            return;
        }

        $known = $this->loadUnitByRef[$ref] ?? null;

        if ($known === null) {
            $this->loadUnitByRef[$ref] = trim($unit);
        } elseif ($known !== trim($unit)) {
            $this->error("{$path}.load_unit", "\"{$ref}\" の単位は \"{$known}\" です。同じ種目の単位は 1 つにそろえてください（kg と bpm のように混ぜられません）");
        }
    }

    /**
     * この形式にない項目を、保存されない項目として警告に積む（R07）。
     *
     * @param  array<string, mixed>  $data
     * @param  key-of<self::KNOWN_KEYS>  $kind
     */
    private function checkKnownKeys(array $data, string $kind, string $path): void
    {
        foreach (array_keys($data) as $field) {
            if (! in_array($field, self::KNOWN_KEYS[$kind], true)) {
                $where = $path === '' ? (string) $field : "{$path}.{$field}";
                $this->warnings[] = "{$where}: この形式にない項目のため、保存されません";
            }
        }
    }

    /**
     * 大文字小文字だけが違う値も重複として扱う（DB の照合順序によっては同じ値になる。R14）。
     *
     * @param  array<string, string>  $seen  大文字小文字をそろえた値 => 最初に書かれた値
     */
    private function checkUnique(array &$seen, string $value, string $path): void
    {
        $folded = mb_strtolower($value);

        if (! array_key_exists($folded, $seen)) {
            $seen[$folded] = $value;

            return;
        }

        $this->error($path, $seen[$folded] === $value
            ? "\"{$value}\" が重複しています"
            : "\"{$value}\" は \"{$seen[$folded]}\" と大文字小文字しか違いません。別の名前にしてください");
    }

    // ---------------------------------------------------------------- helpers

    private function error(string $path, string $message): void
    {
        $this->errors[] = "{$path}: {$message}";
    }

    /**
     * JSON のオブジェクト（連想配列）か。空のオブジェクト {} も含む。
     */
    private function isObject(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }

    private function isNonEmptyList(mixed $value): bool
    {
        return is_array($value) && $value !== [] && array_is_list($value);
    }

    private function isNumber(mixed $value): bool
    {
        return is_int($value) || is_float($value);
    }

    private function describe(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : gettype($value);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requiredString(array $data, string $field, string $path, int $max): ?string
    {
        $value = $data[$field] ?? null;

        if (! is_string($value) || trim($value) === '') {
            $this->error("{$path}.{$field}", '文字列で書いてください（必須）');

            return null;
        }

        if (mb_strlen($value) > $max) {
            $this->error("{$path}.{$field}", "{$max} 文字以内にしてください");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function optionalString(array $data, string $field, string $path, int $max): void
    {
        if (! array_key_exists($field, $data) || $data[$field] === null) {
            return;
        }

        if (! is_string($data[$field])) {
            $this->error("{$path}.{$field}", '文字列で書いてください');

            return;
        }

        if (mb_strlen($data[$field]) > $max) {
            $this->error("{$path}.{$field}", "{$max} 文字以内にしてください");
        }
    }

    /**
     * ファイルの中だけで使う名前（英数字と - _）。
     *
     * @param  array<string, mixed>  $data
     */
    private function key(array $data, string $field, string $path): ?string
    {
        $value = $data[$field] ?? null;

        if (! is_string($value) || preg_match('/^[A-Za-z0-9_-]{1,50}$/', $value) !== 1) {
            $this->error("{$path}.{$field}", '英数字と - _ で 50 文字以内にしてください（必須）');

            return null;
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  class-string<BackedEnum>  $enum
     */
    private function requiredEnum(array $data, string $field, string $path, string $enum): ?string
    {
        $value = $data[$field] ?? null;
        $allowed = array_map(fn (BackedEnum $case): string|int => $case->value, $enum::cases());

        if (! in_array($value, $allowed, true)) {
            $this->error("{$path}.{$field}", implode(' / ', $allowed).' のどれかにしてください');

            return null;
        }

        return (string) $value;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  class-string<BackedEnum>  $enum
     */
    private function optionalEnum(array $data, string $field, string $path, string $enum): void
    {
        if (array_key_exists($field, $data) && $data[$field] !== null) {
            $this->requiredEnum($data, $field, $path, $enum);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function optionalInt(array $data, string $field, string $path, int $min, int $max): void
    {
        if (! array_key_exists($field, $data) || $data[$field] === null) {
            return;
        }

        $value = $data[$field];

        if (! is_int($value) || $value < $min || $value > $max) {
            $this->error("{$path}.{$field}", "{$min}〜{$max} の整数にしてください");
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  int  $decimals  小数の桁の上限（DB の decimal の桁。丸めて保存しないよう、超えたら止める）
     */
    private function optionalNumber(array $data, string $field, string $path, float $min, float $max, int $decimals): void
    {
        if (! array_key_exists($field, $data) || $data[$field] === null) {
            return;
        }

        $value = $data[$field];

        if (! $this->isNumber($value) || ! is_finite((float) $value) || $value < $min || $value > $max) {
            $this->error("{$path}.{$field}", "{$min}〜{$max} の数値にしてください");

            return;
        }

        $scaled = (float) $value * (10 ** $decimals);

        if (abs($scaled - round($scaled)) > 1e-6) {
            $this->error("{$path}.{$field}", "小数は {$decimals} 桁までにしてください");
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function optionalBool(array $data, string $field, string $path): void
    {
        if (array_key_exists($field, $data) && $data[$field] !== null && ! is_bool($data[$field])) {
            $this->error("{$path}.{$field}", 'true か false にしてください');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function date(array $data, string $field, string $path): ?CarbonImmutable
    {
        $value = $data[$field] ?? null;

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            $this->error("{$path}.{$field}", 'YYYY-MM-DD の形で書いてください（必須）');

            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === null || $date->toDateString() !== $value) {
            $this->error("{$path}.{$field}", 'ありえない日付です');

            return null;
        }

        return $date;
    }
}
