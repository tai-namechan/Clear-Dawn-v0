<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 機能「課題管理」を足す移行（ADR-0014 §0）。全部を選んでいた利用者にだけ足し、ほかは変えない。
 */
class AddIssuesFeatureMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_users_who_chose_every_previous_feature_get_issues(): void
    {
        $all = User::factory()->create(['features' => ['today', 'meals', 'condition', 'practice']]);
        $custom = User::factory()->create(['features' => ['meals', 'practice']]);
        $unchosen = User::factory()->withoutChosenFeatures()->create();

        (require base_path('database/migrations/2026_12_10_185117_add_issues_feature_to_users.php'))->up();

        $this->assertSame(['today', 'issues', 'practice', 'meals', 'condition'], $all->fresh()->features->map->value->all());
        $this->assertSame(['meals', 'practice'], $custom->fresh()->features->map->value->all());
        $this->assertNull($unchosen->fresh()->features);

        // もう一度流しても重ならない。
        (require base_path('database/migrations/2026_12_10_185117_add_issues_feature_to_users.php'))->up();
        $this->assertSame(['today', 'issues', 'practice', 'meals', 'condition'], $all->fresh()->features->map->value->all());
    }
}
