<?php

namespace Database\Factories;

use App\Enums\RevisionStatus;
use App\Models\Protocol;
use App\Models\ProtocolRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProtocolRevision>
 */
class ProtocolRevisionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'protocol_id' => Protocol::factory(),
            'round_number' => 0,
            'status' => RevisionStatus::Submitted,
            'submitted_at' => now(),
        ];
    }
}
