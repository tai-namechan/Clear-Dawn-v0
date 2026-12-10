<?php

namespace Tests\Feature\Settings;

use App\Enums\AppTheme;
use App\Enums\ThemeSeason;
use App\Enums\ThemeSport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('appearance.edit'))->assertRedirect(route('login'));
        $this->patch(route('appearance.update'), ['theme' => 'wa'])->assertRedirect(route('login'));
    }

    public function test_new_users_start_with_the_standard_theme(): void
    {
        $user = User::factory()->create();

        $this->assertSame(AppTheme::Standard, $user->theme);
        $this->assertSame(AppTheme::Standard, $user->fresh()->theme);
        $this->assertSame(ThemeSeason::Auto, $user->fresh()->theme_season);
        $this->assertSame(ThemeSport::Baseball, $user->fresh()->theme_sport);
    }

    public function test_appearance_page_lists_every_theme_and_shares_the_current_one(): void
    {
        $user = User::factory()->create(['theme' => AppTheme::Wa]);

        $this->actingAs($user)
            ->get(route('appearance.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Appearance')
                ->has('themes', count(AppTheme::cases()))
                ->where('themes.0.value', 'standard')
                ->where('themes.0.label', 'スタンダード')
                ->where('auth.user.theme', 'wa'),
            );
    }

    public function test_the_first_page_load_already_carries_the_users_theme(): void
    {
        $user = User::factory()->create(['theme' => AppTheme::Wa]);

        $this->actingAs($user)
            ->get(route('appearance.edit'))
            ->assertSee('data-cd-theme="wa"', false);
    }

    public function test_guest_pages_use_the_standard_theme(): void
    {
        $this->get(route('login'))->assertSee('data-cd-theme="standard"', false);
    }

    public function test_theme_can_be_changed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('appearance.update'), ['theme' => 'wa'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('appearance.edit'));

        $this->assertSame(AppTheme::Wa, $user->fresh()->theme);
    }

    public function test_unknown_or_missing_theme_is_rejected(): void
    {
        $user = User::factory()->create(['theme' => AppTheme::Wa]);

        foreach ([['theme' => 'neon'], ['theme' => ''], []] as $payload) {
            $this->actingAs($user)
                ->from(route('appearance.edit'))
                ->patch(route('appearance.update'), $payload)
                ->assertSessionHasErrors('theme')
                ->assertRedirect(route('appearance.edit'));
        }

        $this->assertSame(AppTheme::Wa, $user->fresh()->theme);
    }

    public function test_changing_the_theme_only_affects_the_signed_in_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->patch(route('appearance.update'), ['theme' => 'wa']);

        $this->assertSame(AppTheme::Standard, $other->fresh()->theme);
    }

    public function test_appearance_page_offers_seasons_and_sports_with_the_current_selection(): void
    {
        Carbon::setTestNow('2026-07-15 12:00:00');
        $user = User::factory()->create([
            'theme' => AppTheme::Sports,
            'theme_season' => ThemeSeason::Winter,
            'theme_sport' => ThemeSport::Soccer,
        ]);

        $this->actingAs($user)
            ->get(route('appearance.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('seasons', 5)
                ->where('seasons.0', ['value' => 'auto', 'label' => '季節に合わせる'])
                ->has('sports', 3)
                ->where('selection', ['theme' => 'sports', 'season' => 'winter', 'sport' => 'soccer'])
                ->where('currentSeason', 'summer')
                ->where('auth.user.colorTheme', 'sports-soccer'),
            );
    }

    public function test_seasonal_theme_follows_the_month_in_the_users_timezone(): void
    {
        // UTC では 2 月 28 日だが、東京ではもう 3 月 1 日（春）。
        Carbon::setTestNow(Carbon::parse('2026-02-28 16:00:00', 'UTC'));
        $tokyo = User::factory()->create(['theme' => AppTheme::Seasonal, 'timezone' => 'Asia/Tokyo']);
        $london = User::factory()->create(['theme' => AppTheme::Seasonal, 'timezone' => 'Europe/London']);

        $this->actingAs($tokyo)->get(route('appearance.edit'))
            ->assertSee('data-cd-theme="season-spring"', false)
            ->assertInertia(fn (Assert $page) => $page->where('currentSeason', 'spring'));

        $this->actingAs($london)->get(route('appearance.edit'))
            ->assertSee('data-cd-theme="season-winter"', false);
    }

    public function test_a_fixed_season_ignores_the_date(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $user = User::factory()->create(['theme' => AppTheme::Seasonal, 'theme_season' => ThemeSeason::Autumn]);

        $this->actingAs($user)->get(route('appearance.edit'))
            ->assertSee('data-cd-theme="season-autumn"', false);
    }

    public function test_season_and_sport_can_be_saved_and_survive_switching_themes(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('appearance.update'), ['theme' => 'seasonal', 'season' => 'spring'])
            ->assertSessionHasNoErrors();
        $this->actingAs($user)
            ->patch(route('appearance.update'), ['theme' => 'sports', 'sport' => 'basketball'])
            ->assertSessionHasNoErrors();
        // テーマだけを変えても、選んだ季節・競技は残る。
        $this->actingAs($user)
            ->patch(route('appearance.update'), ['theme' => 'standard'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame(AppTheme::Standard, $user->theme);
        $this->assertSame(ThemeSeason::Spring, $user->theme_season);
        $this->assertSame(ThemeSport::Basketball, $user->theme_sport);
    }

    public function test_unknown_season_or_sport_is_rejected(): void
    {
        $user = User::factory()->create();

        foreach ([
            ['theme' => 'seasonal', 'season' => 'rainy'],
            ['theme' => 'seasonal', 'season' => ''],
            ['theme' => 'sports', 'sport' => 'tennis'],
        ] as $payload) {
            $this->actingAs($user)
                ->from(route('appearance.edit'))
                ->patch(route('appearance.update'), $payload)
                ->assertSessionHasErrors(array_key_last($payload));
        }

        $user->refresh();
        $this->assertSame(AppTheme::Standard, $user->theme);
        $this->assertSame(ThemeSeason::Auto, $user->theme_season);
        $this->assertSame(ThemeSport::Baseball, $user->theme_sport);
    }

    public function test_the_full_selection_can_be_saved_at_once(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('appearance.update'), ['theme' => 'standard', 'season' => 'summer', 'sport' => 'soccer'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame(AppTheme::Standard, $user->theme);
        $this->assertSame(ThemeSeason::Summer, $user->theme_season);
        $this->assertSame(ThemeSport::Soccer, $user->theme_sport);
    }
}
