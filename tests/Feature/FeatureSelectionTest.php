<?php

namespace Tests\Feature;

use App\Enums\AppFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 使う機能の選択（docs/product/feature-selection.md）。
 */
class FeatureSelectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_open_or_save_the_selection(): void
    {
        $this->get(route('onboarding.features.edit'))->assertRedirect(route('login'));
        $this->post(route('onboarding.features.store'), ['features' => ['meals']])->assertRedirect(route('login'));
        $this->get(route('features.edit'))->assertRedirect(route('login'));
    }

    public function test_a_newly_registered_user_is_sent_to_choose_features_first(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Dawn-Register-2026!',
            'password_confirmation' => 'Dawn-Register-2026!',
        ]);

        $user = User::query()->where('email', 'test@example.com')->firstOrFail();
        $this->assertFalse($user->hasChosenFeatures());
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('onboarding.features.edit'));
    }

    public function test_choosing_page_starts_with_every_feature_selected(): void
    {
        $user = User::factory()->withoutChosenFeatures()->create();

        $this->actingAs($user)
            ->get(route('onboarding.features.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('onboarding/Features')
                ->has('features', 5)
                ->where('features.0.value', 'today')
                ->where('features.0.label', 'マトリクス')
                ->where('features.1.value', 'issues')
                ->where('selected', ['today', 'issues', 'practice', 'meals', 'condition']),
            );
    }

    public function test_users_who_already_chose_skip_the_choosing_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('onboarding.features.edit'))->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_chosen_features_are_saved_in_navigation_order(): void
    {
        $user = User::factory()->withoutChosenFeatures()->create();

        $this->actingAs($user)
            ->post(route('onboarding.features.store'), ['features' => ['practice', 'today']])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertTrue($user->hasChosenFeatures());
        $this->assertSame([AppFeature::Today, AppFeature::Practice], $user->enabledFeatures());

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.features', ['today', 'practice']));
    }

    public function test_at_least_one_known_feature_is_required(): void
    {
        $user = User::factory()->withoutChosenFeatures()->create();

        foreach ([[], ['features' => []], ['features' => ['tasks']], ['features' => ['meals', 'meals']]] as $payload) {
            $this->actingAs($user)
                ->from(route('onboarding.features.edit'))
                ->post(route('onboarding.features.store'), $payload)
                ->assertSessionHasErrors()
                ->assertRedirect(route('onboarding.features.edit'));
        }

        $this->assertFalse($user->fresh()->hasChosenFeatures());
    }

    public function test_home_opens_the_first_chosen_feature_when_today_is_not_used(): void
    {
        $user = User::factory()->create(['features' => ['condition', 'meals']]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect('/meals');
    }

    public function test_features_can_be_changed_in_settings(): void
    {
        $user = User::factory()->create();
        $chosenAt = $user->features_chosen_at;

        $this->actingAs($user)
            ->get(route('features.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Features')
                ->where('selected', ['today', 'issues', 'practice', 'meals', 'condition']),
            );

        $this->actingAs($user)
            ->patch(route('features.update'), ['features' => ['meals']])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('features.edit'));

        $user->refresh();
        $this->assertSame([AppFeature::Meals], $user->enabledFeatures());
        $this->assertEquals($chosenAt->toDateTimeString(), $user->features_chosen_at->toDateTimeString());

        $this->actingAs($user)
            ->from(route('features.edit'))
            ->patch(route('features.update'), ['features' => []])
            ->assertSessionHasErrors('features');
        $this->assertSame([AppFeature::Meals], $user->fresh()->enabledFeatures());
    }

    public function test_changing_features_only_affects_the_signed_in_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->patch(route('features.update'), ['features' => ['meals']]);

        $this->assertSame(AppFeature::cases(), $other->fresh()->enabledFeatures());
    }
}
