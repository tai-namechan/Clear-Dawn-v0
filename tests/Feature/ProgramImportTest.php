<?php

namespace Tests\Feature;

use App\Enums\ProgramVersionStatus;
use App\Enums\ProgressionMode;
use App\Enums\RoutineItemCategory;
use App\Enums\TrackingType;
use App\Models\Program;
use App\Models\ProgramStepItem;
use App\Models\ProgramWeekItemPrescription;
use App\Models\RoutineItem;
use App\Models\User;
use App\Services\PlanImport\PlanImportDrafts;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
     * プレビューで最初から選ばれている種目の選択（画面で何も変えずに「登録する」を押したときに送られる値）。
     *
     * @return array<string, string>
     */
    private function defaultItemChoices(User $user, string $token): array
    {
        return collect($this->summary($user, $token)['items']['matches'])
            ->filter(fn (array $match): bool => $match['defaultChoice'] !== null)
            ->mapWithKeys(fn (array $match): array => [$match['key'] => $match['defaultChoice']])
            ->all();
    }

    /**
     * 画面で何も変えずに登録する。
     */
    private function storeWithDefaults(User $user, string $token, string $mode): TestResponse
    {
        return $this->actingAs($user)->post(route('programs.import.store'), [
            'token' => $token,
            'mode' => $mode,
            'items' => $this->defaultItemChoices($user, $token),
        ]);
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
                ->where('summary.items.newNames', ['音階'])
                ->where('summary.items.matches', [])
                ->where('summary.existingProgram', null)
                ->where('summary.separateName', null)
                ->where('planWarnings', []),
            );

        $response = $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new']);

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

        $this->actingAs($user)
            ->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new'])
            ->assertSessionHasErrors('token');
        $this->assertSame(0, Program::query()->count());
    }

    public function test_a_single_compatible_item_is_offered_and_reused_ignoring_spaces_width_and_case(): void
    {
        $user = User::factory()->create();
        $existing = $this->existingItem($user, ['name' => 'Ｓｃａｌｅ 音階']);
        $plan = $this->example();
        $plan['items'][0]['name'] = ' scale  音階 ';

        $token = $this->previewToken($user, $plan);
        $summary = $this->summary($user, $token);
        $this->assertSame([], $summary['items']['newNames']);
        $this->assertSame($existing->id, $summary['items']['matches'][0]['defaultChoice']);
        $this->assertTrue($summary['items']['matches'][0]['candidates'][0]['compatible']);

        $this->storeWithDefaults($user, $token, 'new')->assertSessionHasNoErrors();

        $this->assertSame(1, RoutineItem::query()->where('user_id', $user->id)->count());
        $this->assertSame($existing->id, ProgramStepItem::query()->sole()->routine_item_id);
    }

    public function test_a_same_named_program_gets_a_new_version_and_keeps_the_old_one(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $this->previewToken($user, $this->example()), 'mode' => 'new']);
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
        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $this->previewToken($user, $this->example()), 'mode' => 'new']);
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

        $this->actingAs(User::factory()->create())
            ->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new'])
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

        $this->actingAs($user)
            ->from(route('programs.import.create', ['token' => $token]))
            ->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new'])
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

    public function test_a_same_named_item_with_another_tracking_type_is_not_reused(): void
    {
        $user = User::factory()->create();
        $reps = $this->existingItem($user, ['tracking_type' => TrackingType::Reps]);
        $inactive = $this->existingItem($user, ['is_active' => false]);
        $token = $this->previewToken($user, $this->example());

        $match = $this->summary($user, $token)['items']['matches'][0];
        $this->assertSame('new', $match['defaultChoice']);
        $this->assertSame(
            [[$reps->id, false, '記録の仕方が違うため'], [$inactive->id, false, '使っていない種目のため']],
            array_map(fn (array $candidate): array => [$candidate['id'], $candidate['compatible'], $candidate['reason']], $match['candidates']),
        );

        // 使えない候補を選んで送っても結びつけない（何も登録しない）。
        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new', 'items' => ['scale' => $reps->id]])
            ->assertSessionHasErrors('items');
        $this->assertSame(0, Program::query()->count());

        $this->storeWithDefaults($user, $token, 'new')->assertSessionHasNoErrors();

        $stepItem = ProgramStepItem::query()->sole();
        $this->assertNotContains($stepItem->routine_item_id, [$reps->id, $inactive->id]);
        $this->assertSame(TrackingType::Duration, $stepItem->routineItem->tracking_type);
        $this->assertSame(TrackingType::Reps, $reps->fresh()->tracking_type);
    }

    public function test_several_compatible_items_must_be_chosen_before_storing(): void
    {
        $user = User::factory()->create();
        $first = $this->existingItem($user);
        $second = $this->existingItem($user, ['name' => ' 音階']);
        $token = $this->previewToken($user, $this->example());

        $this->assertNull($this->summary($user, $token)['items']['matches'][0]['defaultChoice']);

        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new'])
            ->assertSessionHasErrors('items');
        $this->assertSame(0, Program::query()->count());
        $this->assertSame(2, RoutineItem::query()->count());

        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new', 'items' => ['scale' => $second->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame($second->id, ProgramStepItem::query()->sole()->routine_item_id);
        $this->assertNotSame($first->id, $second->id);
    }

    public function test_a_new_item_can_be_chosen_even_when_a_compatible_one_exists(): void
    {
        $user = User::factory()->create();
        $existing = $this->existingItem($user);
        $token = $this->previewToken($user, $this->example());

        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new', 'items' => ['scale' => 'new']])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, RoutineItem::query()->count());
        $this->assertNotSame($existing->id, ProgramStepItem::query()->sole()->routine_item_id);
    }

    public function test_a_choice_that_became_unusable_after_the_preview_stores_nothing(): void
    {
        $user = User::factory()->create();
        $existing = $this->existingItem($user);
        $token = $this->previewToken($user, $this->example());
        $choices = $this->defaultItemChoices($user, $token);

        $existing->update(['is_active' => false]);

        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new', 'items' => $choices])
            ->assertSessionHasErrors(['items' => '「音階」で選んだ種目が、いまは使えません（プレビューのあとで変わりました）。もう一度読み込んでください。']);

        $this->assertSame(0, Program::query()->count());
        $this->assertSame(1, RoutineItem::query()->count());
    }

    public function test_another_users_item_is_never_a_candidate_or_choice(): void
    {
        $user = User::factory()->create();
        $foreign = $this->existingItem(User::factory()->create());
        $token = $this->previewToken($user, $this->example());

        $this->assertSame([], $this->summary($user, $token)['items']['matches']);

        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new', 'items' => ['scale' => $foreign->id]])
            ->assertSessionHasErrors('items');
        $this->assertSame(0, Program::query()->count());
        $this->assertSame(1, RoutineItem::query()->count());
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

    public function test_unknown_fields_must_be_acknowledged_before_storing(): void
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

        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new'])
            ->assertSessionHasErrors('accept_ignored');
        $this->assertSame(0, Program::query()->count());

        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new', 'accept_ignored' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Program::query()->count());
    }

    public function test_a_failure_after_the_old_version_was_superseded_rolls_everything_back(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $this->previewToken($user, $this->example()), 'mode' => 'new']);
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

    public function test_choices_for_numeric_only_item_keys_are_kept(): void
    {
        $user = User::factory()->create();
        $existing = $this->existingItem($user);
        $plan = $this->example();
        $plan['items'][0]['key'] = '123';
        $plan['days'][0]['steps'][0]['items'][0]['item'] = '123';
        $token = $this->previewToken($user, $plan);

        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $token, 'mode' => 'new', 'items' => ['123' => $existing->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame($existing->id, ProgramStepItem::query()->sole()->routine_item_id);
    }
}
