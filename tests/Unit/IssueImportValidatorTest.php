<?php

namespace Tests\Unit;

use App\Services\IssueImport\IssueImportReader;
use App\Services\IssueImport\IssueImportValidator;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 取り込む課題の読み込みと検証（docs/product/issue-import.md）。
 */
class IssueImportValidatorTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function example(): array
    {
        return json_decode((string) file_get_contents(resource_path('issue-import/example.json')), true);
    }

    public function test_the_bundled_example_is_valid_and_normalized_without_filling_values(): void
    {
        $validator = new IssueImportValidator;

        $this->assertSame([], $validator->validate($this->example()));
        $this->assertSame([], $validator->warnings());
        $this->assertSame([
            ['key' => 'research', 'parent' => null, 'attributes' => ['title' => '技術資料を整理する', 'status' => 'ongoing']],
            ['key' => null, 'parent' => 'research', 'attributes' => [
                'title' => '通信経路を図にする', 'status' => 'not_started', 'starts_on' => '2026-12-14', 'due_on' => '2026-12-18', 'estimate_minutes' => 90,
            ]],
        ], $validator->issues());
    }

    public function test_status_accepts_japanese_labels_and_fixed_values_and_zero_minutes_stays_zero(): void
    {
        $validator = new IssueImportValidator;
        $validator->validate(['format' => 'clear-dawn-issues', 'version' => 1, 'issues' => [
            ['title' => 'a', 'status' => 'in_progress', 'estimate_minutes' => 0],
            ['title' => 'b', 'status' => ' 未確認 '],
        ]]);

        $this->assertSame(['in_progress', 'unverified'], array_column(array_column($validator->issues(), 'attributes'), 'status'));
        $this->assertSame(0, $validator->issues()[0]['attributes']['estimate_minutes']);
    }

    /**
     * @return array<string, array{Closure(array<string, mixed>): array<string, mixed>, string}>
     */
    public static function brokenFiles(): array
    {
        return [
            '形式の名前が違う' => [fn (array $data) => [...$data, 'format' => 'clear-dawn-plan'], 'format: "clear-dawn-issues" と書いてください'],
            '課題がない' => [fn (array $data) => [...$data, 'issues' => []], 'issues: 課題を 1 つ以上、配列で書いてください'],
            'タイトルがない' => [function (array $data) {
                unset($data['issues'][0]['title']);

                return $data;
            }, 'issues[0].title: タイトルを書いてください（必須）'],
            '知らない状態' => [function (array $data) {
                $data['issues'][1]['status'] = '完了済み';

                return $data;
            }, 'issues[1].status: 進行中・確認待ち・完了・継続・構想・保留・未着手・未確認 のどれかにしてください（必須）'],
            '期日が開始日より前' => [function (array $data) {
                $data['issues'][1]['due_on'] = '2026-12-01';

                return $data;
            }, 'issues[1].due_on: 期日は開始日以降にしてください'],
            'ありえない日付' => [function (array $data) {
                $data['issues'][1]['starts_on'] = '2026-02-30';

                return $data;
            }, 'issues[1].starts_on: ありえない日付です'],
            'マイナスの見積' => [function (array $data) {
                $data['issues'][1]['estimate_minutes'] = -5;

                return $data;
            }, 'issues[1].estimate_minutes: 0〜525600 の整数（分）にしてください'],
            'ない親' => [function (array $data) {
                $data['issues'][1]['parent'] = 'reserch';

                return $data;
            }, 'issues[1].parent: "reserch" という key の課題はこのファイルにありません'],
            '孫' => [function (array $data) {
                $data['issues'][1]['key'] = 'network';
                $data['issues'][] = ['parent' => 'network', 'title' => '孫', 'status' => '未着手'];

                return $data;
            }, 'issues[2].parent: "network" にも親があります。親子は 2 階層までです'],
            '自分自身が親' => [function (array $data) {
                $data['issues'][0]['parent'] = 'research';

                return $data;
            }, 'issues[0].parent: 自分自身を親にはできません'],
            '大文字小文字だけ違う key' => [function (array $data) {
                $data['issues'][1]['key'] = 'Research';

                return $data;
            }, 'issues[1].key: "Research" は "research" と大文字小文字しか違いません。別の名前にしてください'],
        ];
    }

    /**
     * @param  Closure(array<string, mixed>): array<string, mixed>  $break
     */
    #[DataProvider('brokenFiles')]
    public function test_each_problem_is_reported_with_its_place(Closure $break, string $expected): void
    {
        $validator = new IssueImportValidator;

        $this->assertContains($expected, $validator->validate($break($this->example())));
        $this->assertSame([], $validator->issues());
    }

    public function test_unknown_fields_are_warnings_not_errors(): void
    {
        $data = $this->example();
        $data['issues'][0]['category'] = '学習';
        $validator = new IssueImportValidator;

        $this->assertSame([], $validator->validate($data));
        $this->assertSame(['issues[0].category: この形式にない項目のため、保存されません'], $validator->warnings());
    }

    public function test_a_csv_file_becomes_the_same_issues_with_row_numbers_for_errors(): void
    {
        $csv = "\u{FEFF}key,parent,title,status,due_on,estimate_minutes,担当\n"
            ."research,,技術資料を整理する,継続,,,田中\n"
            .",research,\"通信経路を\n図にする\",未着手,2026-12-18,90,\n";

        $read = (new IssueImportReader)->read($csv);
        $validator = new IssueImportValidator;

        $this->assertSame([], $read['errors']);
        $this->assertSame(['列 担当: この形式にない項目のため、保存されません'], $read['warnings']);
        $this->assertSame(['2行目', '3行目'], $read['paths']);
        $this->assertSame([], $validator->validate($read['data'], $read['paths']));
        $this->assertSame("通信経路を\n図にする", $validator->issues()[1]['attributes']['title']);
        $this->assertSame(90, $validator->issues()[1]['attributes']['estimate_minutes']);
        $this->assertArrayNotHasKey('due_on', $validator->issues()[0]['attributes']);

        // 引用符の中の改行を数えて、次の行の番号を合わせる。
        $broken = (new IssueImportReader)->read("title,status\n\"a\nb\",未着手\nc,完了済み\n");
        $this->assertContains('4行目.status: 進行中・確認待ち・完了・継続・構想・保留・未着手・未確認 のどれかにしてください（必須）', $validator->validate($broken['data'], $broken['paths']));
    }

    public function test_csv_values_are_read_as_text_not_formulas(): void
    {
        $read = (new IssueImportReader)->read("title,status\n=HYPERLINK(\"x\"),未着手\n");
        $validator = new IssueImportValidator;
        $validator->validate($read['data'], $read['paths']);

        $this->assertSame('=HYPERLINK("x")', $validator->issues()[0]['attributes']['title']);
    }

    public function test_broken_csv_headers_and_rows_are_reported(): void
    {
        $reader = new IssueImportReader;

        $this->assertSame(['1行目: 見出しに status がありません（必須）'], $reader->read("title,due_on\na,2026-12-01\n")['errors']);
        $this->assertSame(['1行目: 見出し title が重複しています'], $reader->read("title,title,status\na,b,未着手\n")['errors']);
        $this->assertSame(['2行目: 列の数（3）が見出し（2）と合いません'], $reader->read("title,status\na,未着手,余分\n")['errors']);
        $this->assertStringStartsWith('JSON として読めません', $reader->read('{"format": ')['errors'][0]);
    }

    public function test_a_badly_broken_or_too_long_csv_stops_early(): void
    {
        $reader = new IssueImportReader;

        $broken = $reader->read("title,status\n".str_repeat("a,b,c\n", 600));
        $this->assertCount(IssueImportValidator::MAX_ERRORS, $broken['errors']);

        $long = $reader->read("title,status\n".str_repeat("a,未着手\n", 600));
        $this->assertCount(IssueImportValidator::MAX_ISSUES + 1, $long['data']['issues']);
        $this->assertSame(['issues: 課題は 500 件までです'], (new IssueImportValidator)->validate($long['data'], $long['paths']));
    }
}
