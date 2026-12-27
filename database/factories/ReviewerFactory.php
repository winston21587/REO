<?php

namespace Database\Factories;

use App\Models\Reviewer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reviewer>
 */
class ReviewerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->reviewer(),
            'expertise' => 'Public Health, Social Sciences, Research Ethics',
            'affiliation' => 'Western Mindanao State University',
            'show_researcher_identity' => false,
            'is_available' => true,
        ];
    }

    public function unblinded(): static
    {
        return $this->state(fn () => ['show_researcher_identity' => true]);
    }
}
