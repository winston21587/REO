<?php

namespace Database\Factories;

use App\Models\DocumentRequirement;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DocumentRequirement>
 */
class DocumentRequirementFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'slug' => Str::slug($name),
            'name' => ucwords($name),
            'description' => fake()->sentence(),
            'file_type' => 'PDF',
            'is_mandatory' => true,
            'is_multiple' => false,
            'is_viewable_for_reviewer' => true,
            'is_downloadable_for_reviewer' => true,
            'sort_order' => 1,
            'is_active' => true,
        ];
    }
}
