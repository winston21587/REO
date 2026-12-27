<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'middle_name' => fake()->optional(0.3)->randomLetter() . '.',
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('Password123!'),
            'role' => UserRole::Researcher,
            'is_active' => true,
            'require_password_change' => false,
            'email_verified_at' => now(),
            'email_preferences' => ['enabled' => true, 'workflow_updates' => true],
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function requiresPasswordChange(): static
    {
        return $this->state(fn () => ['require_password_change' => true]);
    }

    public function researcher(): static
    {
        return $this->state(fn () => ['role' => UserRole::Researcher]);
    }

    public function reviewer(): static
    {
        return $this->state(fn () => ['role' => UserRole::Reviewer]);
    }

    public function secretariat(): static
    {
        return $this->state(fn () => ['role' => UserRole::Admin]);
    }

    public function chair(): static
    {
        return $this->state(fn () => ['role' => UserRole::Chair]);
    }

    public function superAdmin(): static
    {
        return $this->state(fn () => ['role' => UserRole::SuperAdmin]);
    }
}
