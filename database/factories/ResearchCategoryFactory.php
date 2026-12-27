<?php

namespace Database\Factories;

use App\Models\ResearchCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResearchCategory>
 */
class ResearchCategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'classification' => 'Course Requirement',
            'name' => fake()->unique()->words(2, true),
            'fee' => 500.00,
            'is_active' => true,
            'sort_order' => 1,
        ];
    }
}
