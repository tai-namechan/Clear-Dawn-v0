<?php

namespace Tests\Feature\Settings;

use App\Enums\AppTheme;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
