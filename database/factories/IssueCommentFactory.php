<?php

namespace Database\Factories;

use App\Models\Issue;
use App\Models\IssueComment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IssueComment>
 */
class IssueCommentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'issue_id' => Issue::factory(),
            'user_id' => fn (array $attributes) => Issue::query()->whereKey($attributes['issue_id'])->value('user_id'),
            'body' => fake()->sentence(),
            'revision' => 1,
            'deleted_at' => null,
        ];
    }
}
