<?php

namespace Database\Factories;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Issue>
 */
class IssueFactory extends Factory
{
    /** @var int ファクトリーで作る課題のキーの連番（テスト内で重ならないように） */
    private static int $sequence = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'issue_key' => sprintf('CD-%06d', ++self::$sequence),
            'parent_issue_id' => null,
            'life_area_id' => null,
            'goal_id' => null,
            'title' => fake()->sentence(3),
            'description' => null,
            'status' => IssueStatus::NotStarted,
            'starts_on' => null,
            'due_on' => null,
            'priority' => null,
            'estimate_minutes' => null,
            'revision' => 1,
            'archived_at' => null,
        ];
    }

    public function childOf(Issue $parent): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $parent->user_id,
            'parent_issue_id' => $parent->id,
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => ['archived_at' => now()]);
    }
}
