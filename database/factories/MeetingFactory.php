<?php

namespace Database\Factories;

use App\Models\Meeting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Meeting>
 */
class MeetingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => 'REOC Regular En Banc Meeting - ' . fake()->monthName(),
            'type' => 'Regular',
            'meeting_date' => now()->addDays(7)->setTime(9, 0),
            'venue' => 'WMSU REOC Conference Room',
            'status' => 'Scheduled',
            'agenda_status' => 'Draft',
        ];
    }
}
