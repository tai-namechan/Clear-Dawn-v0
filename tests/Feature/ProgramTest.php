<?php

namespace Tests\Feature;

use App\Models\PersonalProfileEntry;
use App\Models\Program;
use App\Models\ProgramStepItem;
use App\Models\User;
use App\Services\InstallElevenWeekProgramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProgramTest extends TestCase
{
    use RefreshDatabase;

    private function installProgram(User $user): Program
    {
        return app(InstallElevenWeekProgramService::class)->handle($user);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $program = Program::factory()->create();

        $this->get(route('programs.index'))->assertRedirect(route('login'));
        $this->get(route('programs.show', $program))->assertRedirect(route('login'));
        $this->get(route('programs.roadmap', $program))->assertRedirect(route('login'));
    }

    public function test_index_lists_only_the_authenticated_users_programs(): void
    {
        $user = User::factory()->create();
        $this->installProgram($user);
        Program::factory()->create(['name' => '他人のプログラム']);

        $this->actingAs($user)
            ->get(route('programs.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Programs/Index')
                ->has('programs', 1)
                ->where('programs.0.name', InstallElevenWeekProgramService::PROGRAM_NAME)
                ->where('programs.0.active_version.week_count', 11)
                ->where('programs.0.active_version.day_count', 7));
    }

    public function test_users_cannot_view_other_users_programs(): void
    {
        $user = User::factory()->create();
        $otherProgram = Program::factory()->create();

        $this->actingAs($user)->get(route('programs.show', $otherProgram))->assertForbidden();
        $this->actingAs($user)->get(route('programs.roadmap', $otherProgram))->assertForbidden();
    }

    public function test_show_displays_program_structure(): void
    {
        $user = User::factory()->create();
        $program = $this->installProgram($user);

        $this->actingAs($user)
            ->get(route('programs.show', $program))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Programs/Show')
                ->where('program.name', InstallElevenWeekProgramService::PROGRAM_NAME)
                ->has('program.active_version.phases', 5)
                ->has('program.active_version.day_templates', 7)
                ->has('program.active_version.constraints', 10)
                ->has('program.active_version.day_templates.1.choice_group.options', 4));
    }

    /**
     * ロードマップの props（roadmap）。
     *
     * @return array<string, mixed>
     */
    private function roadmap(User $user, Program $program): array
    {
        $props = [];
        $this->actingAs($user)->get(route('programs.roadmap', $program))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $page->component('Programs/Roadmap');
                $props = $page->toArray()['props'];
            });

        return $props['roadmap'];
    }

    /**
     * 週のロードマップの行を、種目名で探す。
     *
     * @param  array<string, mixed>  $week
     * @return array<string, mixed>
     */
    private function rowFor(array $week, string $itemName): array
    {
        return collect($week['days'])->flatMap(fn (array $day): array => $day['rows'])
            ->firstOrFail(fn (array $row): bool => $row['item_name'] === $itemName);
    }

    public function test_roadmap_lists_every_item_of_each_day_not_only_weekly_ones(): void
    {
        $user = User::factory()->create();
        $program = $this->installProgram($user);
        $version = $program->activeVersion()->sole();

        $roadmap = $this->roadmap($user, $program);

        $this->assertCount(5, $roadmap['phases']);
        $this->assertCount(11, $roadmap['weeks']);
        $this->assertCount(7, $roadmap['day_templates']);

        // 週別処方の有無にかかわらず、その版の種目がすべて週ごとに並ぶ。
        $rowCount = collect($roadmap['weeks'][0]['days'])->sum(fn (array $day): int => count($day['rows']));
        $this->assertSame(
            ProgramStepItem::query()->whereHas('dayStep.dayTemplate', fn ($query) => $query->where('program_version_id', $version->id))->count(),
            $rowCount,
        );

        // 個人1RM 未投入の間は重量を出さず、比率と「1RM未登録」を伝える（0 kg にしない）。
        $bench = $this->rowFor($roadmap['weeks'][0], 'ベンチプレス');
        $this->assertNull($bench['target_load']);
        $this->assertNotNull($bench['percent_of_reference']);
        $this->assertTrue($bench['reference_missing']);
    }

    public function test_roadmap_derives_display_load_from_personal_one_rep_max(): void
    {
        $user = User::factory()->create();
        $program = $this->installProgram($user);

        PersonalProfileEntry::factory()->create([
            'user_id' => $user->id,
            'key' => PersonalProfileEntry::KEY_ONE_RM_BENCH,
            'value_numeric' => 57,
            'unit' => 'kg',
            'effective_from' => '2026-07-01',
        ]);

        $bench = $this->rowFor($this->roadmap($user, $program)['weeks'][0], 'ベンチプレス');

        // 57kg × 0.7456 = 42.4992 → 1.25kg 丸めで 42.5
        $this->assertSame(42.5, $bench['target_load']);
        $this->assertSame('kg', $bench['load_unit']);
        $this->assertFalse($bench['reference_missing']);
    }

    public function test_roadmap_shows_fixed_weekly_values_in_their_own_unit(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->post(route('programs.import.preview'), [
            'content' => (string) file_get_contents(resource_path('plan-import/example.json')),
        ]);
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
        $fingerprint = null;
        $this->actingAs($user)->get(route('programs.import.create', ['token' => $query['token']]))
            ->assertInertia(function (Assert $page) use (&$fingerprint): void {
                $fingerprint = $page->toArray()['props']['targetFingerprint'];
            });
        $this->actingAs($user)->post(route('programs.import.store'), ['token' => $query['token'], 'mode' => 'new', 'target' => $fingerprint]);
        $program = Program::query()->where('user_id', $user->id)->sole();

        $weeks = $this->roadmap($user, $program)['weeks'];
        $week1 = $this->rowFor($weeks[0], '音階');
        $week2 = $this->rowFor($weeks[1], '音階');

        // 例のファイル: 音階 2 セット × 5 分、W1 は 60 bpm（G dur）、W2 は 66 bpm。
        // 数値は JSON になると 60.0 と 60 の区別がなくなるので、値で比べる。
        $this->assertEquals([60, 'bpm'], [$week1['target_load'], $week1['load_unit']]);
        $this->assertEquals([66, 'bpm'], [$week2['target_load'], $week2['load_unit']]);
        $this->assertEquals([2, 5, 'min'], [$week1['target_blocks'], $week1['target_amount'], $week1['amount_unit']]);
        $this->assertSame(['G dur', '♩=60'], [$week1['intent'], $week1['note']]);
        $this->assertFalse($week1['reference_missing']);
    }
}
