<?php

namespace Tests\Unit;

use App\Services\PlanImport\PlanImportValidator;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 取り込む計画ファイルの検証（docs/product/plan-import.md「検証」）。
 */
class PlanImportValidatorTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function example(): array
    {
        return json_decode((string) file_get_contents(resource_path('plan-import/example.json')), true);
    }

    public function test_the_bundled_example_is_valid(): void
    {
        $this->assertSame([], (new PlanImportValidator)->validate($this->example()));
    }

    public function test_non_objects_are_rejected(): void
    {
        $this->assertSame(['ファイルの中身が JSON のオブジェクト（{ … }）ではありません'], (new PlanImportValidator)->validate([1, 2]));
        $this->assertSame(['ファイルの中身が JSON のオブジェクト（{ … }）ではありません'], (new PlanImportValidator)->validate('plan'));
    }

    /**
     * @return array<string, array{Closure(array<string, mixed>): array<string, mixed>, string}>
     */
    public static function brokenPlans(): array
    {
        return [
            '形式の名前が違う' => [fn (array $plan) => [...$plan, 'format' => 'csv'], 'format: "clear-dawn-plan" と書いてください'],
            '読めない版' => [fn (array $plan) => [...$plan, 'version' => 2], 'version: 読める版は 1 です'],
            'ありえない日付' => [function (array $plan) {
                $plan['schedule']['starts_on'] = '2026-02-30';

                return $plan;
            }, 'schedule.starts_on: ありえない日付です'],
            '終わりが始まりより前' => [function (array $plan) {
                $plan['schedule']['ends_on'] = '2026-07-01';

                return $plan;
            }, 'schedule.ends_on: 開始日（starts_on）以降の日付にしてください'],
            '週が期間を超える' => [function (array $plan) {
                $plan['schedule']['ends_on'] = '2026-08-01';

                return $plan;
            }, 'weeks: 2 週目の開始日（2026-08-03）が期間の終わり（schedule.ends_on）を過ぎています'],
            '週の番号が飛ぶ' => [function (array $plan) {
                $plan['weeks'][1]['number'] = 3;

                return $plan;
            }, 'weeks[1].number: 2 にしてください（週は 1 から順に並べます）'],
            'どのフェーズにも入らない週' => [function (array $plan) {
                $plan['phases'][0]['weeks'] = [1];

                return $plan;
            }, 'phases: 2 週目がどのフェーズにも入っていません'],
            'フェーズの週が重なる' => [function (array $plan) {
                $plan['phases'][] = ['name' => '技術', 'intent' => 'intensify', 'weeks' => [2]];

                return $plan;
            }, 'phases[1].weeks: 2 週目がほかのフェーズと重なっています'],
            '決まっていない値' => [function (array $plan) {
                $plan['items'][0]['category'] = 'violin';

                return $plan;
            }, 'items[0].category: strength / baseball / mobility / care / music / study / life / other のどれかにしてください'],
            '種目の key が重複' => [function (array $plan) {
                $plan['items'][] = $plan['items'][0];

                return $plan;
            }, 'items[1].key: "scale" が重複しています'],
            '曜日固定なのに曜日がない' => [function (array $plan) {
                unset($plan['days'][0]['weekday']);

                return $plan;
            }, 'days[0].weekday: 曜日固定の DAY は、曜日を 1（月）〜7（日）で書いてください'],
            'ない種目を指す' => [function (array $plan) {
                $plan['days'][0]['steps'][0]['items'][0]['item'] = 'scal';

                return $plan;
            }, 'days[0].steps[0].items[0].item: "scal" という種目は items にありません'],
            'ない選択肢を指す' => [function (array $plan) {
                $plan['days'][0]['steps'][0]['option'] = 'yoga';

                return $plan;
            }, 'days[0].steps[0].option: "yoga" という選択肢はこの DAY の choice.options にありません'],
            '週別処方がない ref を指す' => [function (array $plan) {
                $plan['week_prescriptions'][0]['ref'] = 'scale-b';

                return $plan;
            }, 'week_prescriptions[0].ref: "scale-b" という ref は days の種目にありません'],
            '週別処方が範囲外の週' => [function (array $plan) {
                $plan['week_prescriptions'][0]['week'] = 3;

                return $plan;
            }, 'week_prescriptions[0].week: 週の番号は 1〜2 の整数です'],
            '同じ週と種目の週別処方が 2 つ' => [function (array $plan) {
                $plan['week_prescriptions'][1]['week'] = 1;

                return $plan;
            }, 'week_prescriptions[1]: 1 週目の "scale-a" が重複しています'],
            '知らない基準リフト' => [function (array $plan) {
                $plan['days'][0]['steps'][0]['items'][0]['reference_lift'] = 'one_rm_curl';

                return $plan;
            }, 'days[0].steps[0].items[0].reference_lift: one_rm_bench / one_rm_squat / one_rm_deadlift のどれかにしてください'],
            '週ごとのメモが列の長さを超える' => [function (array $plan) {
                $plan['week_prescriptions'][0]['note'] = str_repeat('あ', 256);

                return $plan;
            }, 'week_prescriptions[0].note: 255 文字以内にしてください'],
            '週のねらいが列の長さを超える' => [function (array $plan) {
                $plan['weeks'][0]['intent'] = str_repeat('あ', 256);

                return $plan;
            }, 'weeks[0].intent: 255 文字以内にしてください'],
            'STEP の目的が列の長さを超える' => [function (array $plan) {
                $plan['days'][0]['steps'][0]['purpose'] = str_repeat('あ', 256);

                return $plan;
            }, 'days[0].steps[0].purpose: 255 文字以内にしてください'],
            '種目のメモが列の長さを超える' => [function (array $plan) {
                $plan['days'][0]['steps'][0]['items'][0]['note'] = str_repeat('あ', 256);

                return $plan;
            }, 'days[0].steps[0].items[0].note: 255 文字以内にしてください'],
            '基準リフトのない種目に週ごとの比' => [function (array $plan) {
                $plan['week_prescriptions'][0]['percent_of_reference'] = 0.75;

                return $plan;
            }, 'week_prescriptions[0].percent_of_reference: "scale-a" の種目に基準リフト（reference_lift）がないため、比では重量を決められません'],
            'DB の列に入らない大きな量' => [function (array $plan) {
                $plan['days'][0]['steps'][0]['items'][0]['amount'] = ['value' => 1000000, 'unit' => 'min'];

                return $plan;
            }, 'days[0].steps[0].items[0].amount.value: 0〜999999.99 の数値にしてください'],
            '単位のない量' => [function (array $plan) {
                $plan['days'][0]['steps'][0]['items'][0]['amount'] = 5;

                return $plan;
            }, 'days[0].steps[0].items[0].amount: { "value": 数値, "unit": "単位" } の形で書いてください'],
        ];
    }

    /**
     * @param  Closure(array<string, mixed>): array<string, mixed>  $break
     */
    #[DataProvider('brokenPlans')]
    public function test_each_problem_is_reported_with_its_place(Closure $break, string $expected): void
    {
        $errors = (new PlanImportValidator)->validate($break($this->example()));

        $this->assertContains($expected, $errors);
    }

    public function test_weekly_percentages_are_accepted_when_the_item_has_a_reference_lift(): void
    {
        $plan = $this->example();
        $plan['days'][0]['steps'][0]['items'][0]['reference_lift'] = 'one_rm_bench';
        $plan['week_prescriptions'][0]['percent_of_reference'] = 0.75;

        $this->assertSame([], (new PlanImportValidator)->validate($plan));
    }

    public function test_every_problem_is_listed_at_once_up_to_the_limit(): void
    {
        $plan = $this->example();
        $plan['items'] = array_map(fn (int $index): array => ['key' => "item-{$index}", 'name' => '', 'category' => 'music', 'tracking' => 'duration'], range(1, 80));

        $errors = (new PlanImportValidator)->validate($plan);

        $this->assertCount(PlanImportValidator::MAX_ERRORS, $errors);
    }
}
