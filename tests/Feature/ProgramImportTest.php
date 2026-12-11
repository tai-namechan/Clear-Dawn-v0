<?php

namespace Tests\Feature;

use App\Enums\ProgramVersionStatus;
use App\Enums\ProgressionMode;
use App\Enums\RoutineItemCategory;
use App\Enums\TrackingType;
use App\Models\PlanImportReceipt;
use App\Models\Program;
use App\Models\ProgramStepItem;
use App\Models\ProgramWeekItemPrescription;
use App\Models\RoutineItem;
use App\Models\RoutinePlan;
use App\Models\User;
use App\Services\PlanImport\ImportPlanService;
use App\Services\PlanImport\PlanImportDrafts;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 計画の取り込み（docs/product/plan-import.md）。
 */
class ProgramImportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function example(): array
    {
        return json_decode((string) file_get_contents(resource_path('plan-import/example.json')), true);
    }

    /**
     * プレビューまで進め、その token を返す。
     *
     * @param  array<string, mixed>  $plan
     */
    private function previewToken(User $user, array $plan): string
    {
        $response = $this->actingAs($user)->post(route('programs.import.preview'), [
            'content' => json_encode($plan, JSON_UNESCAPED_UNICODE),
        ]);
        $response->assertSessionHasNoErrors()->assertRedirect();
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query['token'];
    }

    /**
     * プレビューの要約（画面に渡る props.summary）。
     *
     * @return array<string, mixed>
     */
    private function summary(User $user, string $token): array
    {
        $summary = [];
        $this->actingAs($user)->get(route('programs.import.create', ['token' => $token]))
            ->assertInertia(function (Assert $page) use (&$summary): void {
                $summary = $page->toArray()['props']['summary'];
            });

        return $summary;
    }

    /**
     * プレビューの画面が見せている登録先の指紋（登録のときに送り返す値）。プレビューがなければダミー。
     */
    private function fingerprint(User $user, string $token): string
    {
        $fingerprint = null;
        $this->actingAs($user)->get(route('programs.import.create', ['token' => $token]))
            ->assertInertia(function (Assert $page) use (&$fingerprint): void {
                $fingerprint = $page->toArray()['props']['targetFingerprint'];
            });

        return is_string($fingerprint) ? $fingerprint : str_repeat('0', 64);
    }

    /**
     * 画面で何も変えずに登録する。$target を省くと、今のプレビューの画面を開いてから押したことにする。
     */
    private function storeWithDefaults(User $user, string $token, string $mode, ?string $target = null): TestResponse
    {
        $target ??= $this->fingerprint($user, $token);

        return $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => $mode, 'target' => $target]);
    }

    public function test_guests_cannot_import(): void
    {
        $this->get(route('programs.import.create'))->assertRedirect(route('login'));
        $this->post(route('programs.import.preview'), ['content' => '{}'])->assertRedirect(route('login'));
        $this->post(route('programs.import.store'), ['token' => str_repeat('a', 40), 'mode' => 'new'])->assertRedirect(route('login'));
    }

    public function test_the_import_page_offers_the_example_for_ai(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('programs.import.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Programs/Import')
                ->where('summary', null)
                ->where('planErrors', [])
                ->where('example', fn (string $example): bool => str_contains($example, '"format": "clear-dawn-plan"')),
            );
    }

    public function test_the_documented_example_is_the_bundled_example(): void
    {
        preg_match('/```json\n(.*?)\n```/s', (string) file_get_contents(base_path('docs/product/plan-import.md')), $match);

        $this->assertSame($this->example(), json_decode($match[1], true));
    }

    public function test_the_example_previews_and_imports_as_a_program(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->example());

        $this->actingAs($user)
            ->get(route('programs.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('token', $token)
                ->where('planErrors', [])
                ->where('summary.name', 'ヴァイオリン復帰（例・2週）')
                ->where('summary.weekCount', 2)
                ->where('summary.days.0.when', '毎週月曜')
                ->where('summary.items', ['total' => 1, 'reused' => 0, 'created' => 1])
                ->where('summary.existingProgram', null)
                ->where('summary.separateName', null)
                ->where('planWarnings', []),
            );

        $response = $this->storeWithDefaults($user, $token, 'new');

        $program = Program::query()->where('user_id', $user->id)->sole();
        $response->assertRedirect(route('programs.roadmap', $program));

        $version = $program->versions()->sole();
        $this->assertSame(1, $version->version_number);
        $this->assertSame(ProgramVersionStatus::Active, $version->status);
        $this->assertSame('2026-07-27', $version->starts_on->toDateString());
        $this->assertSame(1, $version->phases()->count());
        $this->assertSame(['2026-07-27', '2026-08-03'], $version->weeks()->orderBy('week_number')->get()->map(fn ($week) => $week->starts_on->toDateString())->all());
        $this->assertSame(1, $version->constraints()->count());

        $day = $version->dayTemplates()->sole();
        $this->assertSame(1, $day->fixed_weekday);
        $stepItem = ProgramStepItem::query()->sole();
        $this->assertSame('bpm', $stepItem->load_unit);
        $this->assertSame(ProgressionMode::Weekly, $stepItem->progression_mode);
        $this->assertSame(2, $stepItem->weekPrescriptions()->count());
        $this->assertSame('音階', RoutineItem::query()->where('user_id', $user->id)->sole()->name);

        // 使い終わった下書きは消す。
        $this->assertNull(app(PlanImportDrafts::class)->get($user, $token));
    }

    public function test_a_json_file_can_be_uploaded(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent('plan.json', json_encode($this->example(), JSON_UNESCAPED_UNICODE));

        $this->actingAs($user)
            ->post(route('programs.import.preview'), ['file' => $file])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    public function test_text_that_is_not_json_is_rejected_before_preview(): void
    {
        $this->actingAs(User::factory()->create())
            ->from(route('programs.import.create'))
            ->post(route('programs.import.preview'), ['content' => "以下が計画です\n{ \"format\": "])
            ->assertSessionHasErrors('content')
            ->assertRedirect(route('programs.import.create'));
    }

    public function test_invalid_plans_list_every_problem_and_cannot_be_stored(): void
    {
        $user = User::factory()->create();
        $plan = $this->example();
        $plan['days'][0]['steps'][0]['items'][0]['item'] = 'scal';
        unset($plan['days'][0]['weekday']);

        $token = $this->previewToken($user, $plan);

        $this->actingAs($user)
            ->get(route('programs.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary', null)
                ->where('planErrors', [
                    'days[0].weekday: 曜日固定の DAY は、曜日を 1（月）〜7（日）で書いてください',
                    'days[0].steps[0].items[0].item: "scal" という種目は items にありません',
                ]),
            );

        $this->storeWithDefaults($user, $token, 'new')->assertSessionHasErrors('token');
        $this->assertSame(0, Program::query()->count());
    }

    public function test_a_compatible_item_is_reused_without_asking_ignoring_spaces_width_and_case(): void
    {
        $user = User::factory()->create();
        $existing = $this->existingItem($user, ['name' => 'Ｓｃａｌｅ 音階']);
        $this->existingItem($user, ['name' => 'scale 音階']);
        $plan = $this->example();
        $plan['items'][0]['name'] = ' scale  音階 ';

        $token = $this->previewToken($user, $plan);
        $this->assertSame(['total' => 1, 'reused' => 1, 'created' => 0], $this->summary($user, $token)['items']);

        $this->storeWithDefaults($user, $token, 'new')->assertSessionHasNoErrors();

        // 条件に合う項目が複数あれば、いちばん古いものを使う。
        $this->assertSame(2, RoutineItem::query()->where('user_id', $user->id)->count());
        $this->assertSame($existing->id, ProgramStepItem::query()->sole()->routine_item_id);
    }

    public function test_a_same_named_program_gets_a_new_version_and_keeps_the_old_one(): void
    {
        $user = User::factory()->create();
        $this->storeWithDefaults($user, $this->previewToken($user, $this->example()), 'new');
        $program = Program::query()->sole();
        $firstVersion = $program->versions()->sole();

        $token = $this->previewToken($user, $this->example());
        $this->actingAs($user)->get(route('programs.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page->where('summary.existingProgram.id', $program->id));

        $this->storeWithDefaults($user, $token, 'version')
            ->assertRedirect(route('programs.roadmap', $program));

        $this->assertSame(1, Program::query()->count());
        $this->assertSame([1, 2], $program->versions()->reorder('version_number')->pluck('version_number')->all());
        $this->assertSame(ProgramVersionStatus::Superseded, $firstVersion->fresh()->status);
        $this->assertSame(ProgramVersionStatus::Active, $program->activeVersion()->sole()->status);
        // 旧版の中身は残る。
        $this->assertSame(1, $firstVersion->dayTemplates()->count());
    }

    public function test_a_same_named_program_can_be_added_separately(): void
    {
        $user = User::factory()->create();
        $this->storeWithDefaults($user, $this->previewToken($user, $this->example()), 'new');
        $token = $this->previewToken($user, $this->example());
        $this->assertSame('ヴァイオリン復帰（例・2週）（2）', $this->summary($user, $token)['separateName']);
        $this->storeWithDefaults($user, $token, 'new')->assertSessionHasNoErrors();

        $this->assertSame(
            ['ヴァイオリン復帰（例・2週）', 'ヴァイオリン復帰（例・2週）（2）'],
            Program::query()->orderBy('created_at')->orderBy('name')->pluck('name')->all(),
        );
    }

    public function test_one_users_preview_cannot_be_used_by_another(): void
    {
        $owner = User::factory()->create();
        $token = $this->previewToken($owner, $this->example());

        $this->storeWithDefaults(User::factory()->create(), $token, 'new', $this->fingerprint($owner, $token))
            ->assertSessionHasErrors('token');
        $this->assertSame(0, Program::query()->count());
    }

    public function test_an_expired_preview_asks_to_load_again(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->example());
        app(PlanImportDrafts::class)->forget($user, $token);

        $this->actingAs($user)->get(route('programs.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page->where('expired', true)->where('token', null)->where('summary', null));
    }

    public function test_a_database_failure_while_registering_leaves_nothing_and_explains(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->example());

        // 登録の途中で DB の制約違反が起きた場合（検証をすり抜けたもの）を再現する。
        RoutineItem::creating(function (): void {
            throw new QueryException('mysql', 'insert into routine_items', [], new \RuntimeException('Data too long'));
        });

        $target = $this->fingerprint($user, $token);
        $this->actingAs($user)
            ->from(route('programs.import.create', ['token' => $token]))
            ->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new', 'target' => $target])
            ->assertSessionHasErrors(['token' => '登録できませんでした（何も登録していません）。中身を確かめて、もう一度読み込んでください。']);

        $this->assertSame(0, Program::query()->count());
        $this->assertSame(0, RoutineItem::query()->count());
        // 下書きは残す（直さずにもう一度押しても同じ結果になるだけで、消すと読み込み直しが必要になる）。
        $this->assertNotNull(app(PlanImportDrafts::class)->get($user, $token));
    }

    /**
     * 利用者の既存の種目（既定は、例のファイルの「音階」と同じ分類・記録の仕方）。
     *
     * @param  array<string, mixed>  $attributes
     */
    private function existingItem(User $user, array $attributes = []): RoutineItem
    {
        return RoutineItem::factory()->create([
            'user_id' => $user->id,
            'name' => '音階',
            'category' => RoutineItemCategory::Music,
            'tracking_type' => TrackingType::Duration,
            'is_active' => true,
            ...$attributes,
        ]);
    }

    public function test_a_same_named_item_with_another_tracking_type_category_or_inactive_is_not_reused(): void
    {
        $user = User::factory()->create();
        $reps = $this->existingItem($user, ['tracking_type' => TrackingType::Reps]);
        $study = $this->existingItem($user, ['category' => RoutineItemCategory::Study]);
        $inactive = $this->existingItem($user, ['is_active' => false]);
        $token = $this->previewToken($user, $this->example());

        $this->assertSame(['total' => 1, 'reused' => 0, 'created' => 1], $this->summary($user, $token)['items']);
        $this->storeWithDefaults($user, $token, 'new')->assertSessionHasNoErrors();

        $stepItem = ProgramStepItem::query()->sole();
        $this->assertNotContains($stepItem->routine_item_id, [$reps->id, $study->id, $inactive->id]);
        $this->assertSame(TrackingType::Duration, $stepItem->routineItem->tracking_type);
        $this->assertSame(TrackingType::Reps, $reps->fresh()->tracking_type);
    }

    public function test_another_users_item_is_never_reused(): void
    {
        $user = User::factory()->create();
        $foreign = $this->existingItem(User::factory()->create());
        $token = $this->previewToken($user, $this->example());

        $this->storeWithDefaults($user, $token, 'new')->assertSessionHasNoErrors();

        $this->assertNotSame($foreign->id, ProgramStepItem::query()->sole()->routine_item_id);
        $this->assertSame($user->id, ProgramStepItem::query()->sole()->routineItem->user_id);
    }

    public function test_program_names_match_ignoring_case_and_width(): void
    {
        $user = User::factory()->create();
        $existing = Program::factory()->create(['user_id' => $user->id, 'name' => 'Violin Return']);
        $plan = $this->example();
        $plan['program']['name'] = 'ｖｉｏｌｉｎ return';

        $token = $this->previewToken($user, $plan);

        $this->assertSame($existing->id, $this->summary($user, $token)['existingProgram']['id']);
    }

    public function test_a_long_name_with_a_suffix_stays_within_the_column_and_matches_the_preview(): void
    {
        $user = User::factory()->create();
        $name = str_repeat('長', 255);
        Program::factory()->create(['user_id' => $user->id, 'name' => $name]);
        $plan = $this->example();
        $plan['program']['name'] = $name;

        $token = $this->previewToken($user, $plan);
        $separateName = $this->summary($user, $token)['separateName'];

        $this->assertSame(255, mb_strlen($separateName));
        $this->assertStringEndsWith('（2）', $separateName);

        $this->storeWithDefaults($user, $token, 'new')->assertSessionHasNoErrors();
        $this->assertTrue(Program::query()->where('name', $separateName)->exists());
    }

    public function test_unknown_fields_are_listed_but_do_not_block_registering(): void
    {
        $user = User::factory()->create();
        $plan = $this->example();
        $plan['program']['goal'] = '10/1 のレッスン';
        $plan['days'][0]['steps'][0]['items'][0]['metronome'] = 60;

        $token = $this->previewToken($user, $plan);
        $this->actingAs($user)->get(route('programs.import.create', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page->where('planWarnings', [
                'program.goal: この形式にない項目のため、保存されません',
                'days[0].steps[0].items[0].metronome: この形式にない項目のため、保存されません',
            ]));

        $this->storeWithDefaults($user, $token, 'new')->assertSessionHasNoErrors();
        $this->assertSame(1, Program::query()->count());
    }

    public function test_a_failure_after_the_old_version_was_superseded_rolls_everything_back(): void
    {
        $user = User::factory()->create();
        $this->storeWithDefaults($user, $this->previewToken($user, $this->example()), 'new');
        $program = Program::query()->sole();
        $program->update(['purpose' => '前の目的']);
        $firstVersion = $program->versions()->sole();
        $counts = $this->tableCounts();

        $plan = $this->example();
        $plan['program']['purpose'] = '新しい目的';
        $plan['items'][] = ['key' => 'etude', 'name' => '練習曲', 'category' => 'music', 'tracking' => 'duration'];
        $token = $this->previewToken($user, $plan);

        // 旧版を superseded にし、新しい版・週・DAY・新しい種目を作ったあと、週別処方の作成中に失敗させる。
        ProgramWeekItemPrescription::creating(function (): void {
            throw new QueryException('mysql', 'insert into program_week_item_prescriptions', [], new \RuntimeException('Deadlock'));
        });

        $this->storeWithDefaults($user, $token, 'version')->assertSessionHasErrors('token');

        $this->assertSame($counts, $this->tableCounts());
        $this->assertSame(ProgramVersionStatus::Active, $firstVersion->fresh()->status);
        $this->assertSame('前の目的', $program->fresh()->purpose);
        $this->assertFalse(RoutineItem::query()->where('name', '練習曲')->exists());
    }

    /**
     * 取り込みで書き込むテーブルの行数。
     *
     * @return array<string, int>
     */
    private function tableCounts(): array
    {
        return collect([
            'programs', 'program_versions', 'program_phases', 'program_weeks', 'program_day_templates', 'program_day_steps',
            'program_step_items', 'program_week_item_prescriptions', 'program_constraints', 'routine_items',
        ])->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])->all();
    }

    public function test_an_imported_plan_becomes_the_days_routine_steps(): void
    {
        // 例のファイルは 2026-07-27（月）から 2 週。DAY A は毎週月曜。
        $this->travelTo(Carbon::parse('2026-07-27 09:00', 'Asia/Tokyo'));
        $user = User::factory()->create();
        $this->storeWithDefaults($user, $this->previewToken($user, $this->example()), 'new')->assertSessionHasNoErrors();

        // 実行・練習を開くと、その日のプランがプログラムから作られる。
        $this->actingAs($user)->get(route('routines.index'))->assertOk();

        $plan = RoutinePlan::query()->where('user_id', $user->id)->whereDate('scheduled_on', '2026-07-27')->sole();
        $step = $plan->steps()->sole();

        $this->assertSame('音階', $step->title);
        $this->assertEquals([60, 'bpm'], [$step->target_load, $step->load_unit]);
        $this->assertEquals([2, 5, 'min'], [$step->target_blocks, $step->target_amount, $step->amount_unit]);
        $this->assertStringContainsString('G dur：♩=60', (string) $step->note);
    }

    public function test_the_same_draft_registers_only_once_and_a_retry_opens_the_first_result(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->example());

        $this->storeWithDefaults($user, $token, 'new')->assertSessionHasNoErrors();
        $program = Program::query()->sole();

        // 二重クリック・やり直し（下書きはもう消えている）。新しく作らず、最初の結果を開く。
        $this->storeWithDefaults($user, $token, 'new')
            ->assertRedirect(route('programs.roadmap', $program))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Program::query()->count());
        $this->assertSame(1, $program->versions()->count());
        $this->assertSame(1, PlanImportReceipt::query()->where('user_id', $user->id)->where('token', $token)->count());
    }

    public function test_the_same_draft_sent_again_with_another_mode_is_not_registered_twice(): void
    {
        $user = User::factory()->create();
        $this->storeWithDefaults($user, $this->previewToken($user, $this->example()), 'new');
        $token = $this->previewToken($user, $this->example());
        $this->storeWithDefaults($user, $token, 'version')->assertSessionHasNoErrors();
        $before = $this->tableCounts();

        $this->storeWithDefaults($user, $token, 'new')
            ->assertSessionHasErrors(['token' => 'この下書きは、すでに新しい版として取り込んであります。別の方法で取り込むときは、もう一度読み込んでください。']);

        $this->assertSame($before, $this->tableCounts());
    }

    public function test_a_same_named_program_created_after_the_preview_stops_registering_until_shown_again(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->example());
        $seen = $this->fingerprint($user, $token);

        // プレビューのあとで、ほかの画面から同じ名前のプログラムができた。
        $other = Program::factory()->create(['user_id' => $user->id, 'name' => 'ヴァイオリン復帰（例・2週）']);

        $this->storeWithDefaults($user, $token, 'new', $seen)
            ->assertSessionHasErrors(['token' => ImportPlanService::STALE_MESSAGE]);
        $this->assertSame(1, Program::query()->count());

        // 表示し直すと、今の登録先（同じ名前のプログラムがある）で確かめてから登録できる。
        $this->assertSame($other->id, $this->summary($user, $token)['existingProgram']['id']);
        $this->storeWithDefaults($user, $token, 'new')->assertSessionHasNoErrors();
        $this->assertTrue(Program::query()->where('name', 'ヴァイオリン復帰（例・2週）（2）')->exists());
    }

    public function test_a_version_revised_after_the_preview_stops_registering(): void
    {
        $user = User::factory()->create();
        $this->storeWithDefaults($user, $this->previewToken($user, $this->example()), 'new');
        $program = Program::query()->sole();
        $first = $this->previewToken($user, $this->example());
        $seen = $this->fingerprint($user, $first);

        // 先に別の下書きで新しい版を作る（first のプレビューで見た有効な版ではなくなる）。
        $this->storeWithDefaults($user, $this->previewToken($user, $this->example()), 'version')->assertSessionHasNoErrors();

        $this->storeWithDefaults($user, $first, 'version', $seen)->assertSessionHasErrors('token');
        $this->assertSame([1, 2], $program->versions()->reorder('version_number')->pluck('version_number')->all());
    }

    public function test_a_compatible_item_created_after_the_preview_stops_registering(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->example());
        $seen = $this->fingerprint($user, $token);
        $this->existingItem($user);

        $this->storeWithDefaults($user, $token, 'new', $seen)->assertSessionHasErrors('token');
        $this->assertSame(0, Program::query()->count());
    }

    public function test_a_new_version_keeps_the_purpose_when_the_file_has_none(): void
    {
        $user = User::factory()->create();
        $this->storeWithDefaults($user, $this->previewToken($user, $this->example()), 'new');
        $program = Program::query()->sole();
        $program->update(['purpose' => 'いまの目的', 'design_philosophy' => 'いまの考え方']);

        $plan = $this->example();
        unset($plan['program']['purpose'], $plan['program']['design_philosophy']);
        $this->storeWithDefaults($user, $this->previewToken($user, $plan), 'version')->assertSessionHasNoErrors();

        $this->assertSame(['いまの目的', 'いまの考え方'], [$program->fresh()->purpose, $program->fresh()->design_philosophy]);
    }

    public function test_receipts_are_unique_per_user_and_draft(): void
    {
        $user = User::factory()->create();
        PlanImportReceipt::query()->create(['user_id' => $user->id, 'token' => str_repeat('a', 40), 'mode' => 'new']);

        $this->expectException(QueryException::class);
        PlanImportReceipt::query()->create(['user_id' => $user->id, 'token' => str_repeat('a', 40), 'mode' => 'version']);
    }

    public function test_opening_the_same_preview_in_another_tab_does_not_confirm_the_first_tab(): void
    {
        $user = User::factory()->create();
        $this->storeWithDefaults($user, $this->previewToken($user, $this->example()), 'new');
        $program = Program::query()->sole();
        $token = $this->previewToken($user, $this->example());

        // タブ A: 今の版を見ている。
        $tabA = $this->fingerprint($user, $token);

        // ほかの下書きで版が改訂され、そのあとタブ B で同じプレビューを開く。
        $this->storeWithDefaults($user, $this->previewToken($user, $this->example()), 'version')->assertSessionHasNoErrors();
        $tabB = $this->fingerprint($user, $token);

        // タブ A のまま押すと止まる（タブ B を開いたことで、タブ A が見ていない版を上書きしない）。
        $this->storeWithDefaults($user, $token, 'version', $tabA)->assertSessionHasErrors('token');
        $this->assertSame(2, $program->versions()->count());

        $this->storeWithDefaults($user, $token, 'version', $tabB)->assertSessionHasNoErrors();
        $this->assertSame(3, $program->versions()->count());
    }

    public function test_registering_needs_the_fingerprint_the_page_showed(): void
    {
        $user = User::factory()->create();
        $token = $this->previewToken($user, $this->example());

        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new'])
            ->assertSessionHasErrors('target');
        $this->assertSame(0, Program::query()->count());
    }
}
