<?php

namespace Database\Factories;

use App\Models\CommitteeMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommitteeMember>
 */
class CommitteeMemberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->chair(),
            'title' => 'Dr.',
            'position_label' => 'Chair, Research Ethics Oversight Committee',
            'signature_path' => null,
        ];
    }
}
