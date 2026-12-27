<?php

namespace Database\Factories;

use App\Models\Researcher;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Researcher>
 */
class ResearcherFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->researcher(),
            'affiliation_type' => 'internal',
            'college_name' => 'College of Computing Studies',
            'department_name' => 'Department of Computer Science',
            'program_name' => 'Bachelor of Science in Computer Science',
            'contact_number' => fake()->numerify('09#########'),
        ];
    }

    public function external(): static
    {
        return $this->state(fn () => [
            'affiliation_type' => 'external',
            'college_id' => null,
            'department_id' => null,
            'program_id' => null,
            'college_name' => fake()->company(),
            'department_name' => null,
            'program_name' => null,
        ]);
    }
}
