<?php

namespace Database\Seeders;

use App\Models\OfficeSchedule;
use Illuminate\Database\Seeder;

class OfficeScheduleSeeder extends Seeder
{
    public function run(): void
    {
        $schedules = [
            [
                'day_range' => 'Monday – Wednesday',
                'activity_title' => 'Application Submission',
                'activity_type' => OfficeSchedule::TYPE_SUBMISSION,
                'time_window' => '8:00 AM – 5:00 PM',
                'notes' => 'New research protocol intake, document screening, and hardcopy submission.',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'day_range' => 'Thursday – Friday',
                'activity_title' => 'Revision Submission',
                'activity_type' => OfficeSchedule::TYPE_REVISION,
                'time_window' => '8:00 AM – 5:00 PM',
                'notes' => 'Submission of revised protocols, modification follow-ups, and compliance re-checks.',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'day_range' => 'Saturday',
                'activity_title' => 'Inquiries & Clearance Claiming',
                'activity_type' => OfficeSchedule::TYPE_CLAIMING,
                'time_window' => '10:00 AM – 3:00 PM',
                'notes' => 'Office release of Ethics Clearance Certificates and general researcher inquiries.',
                'sort_order' => 3,
                'is_active' => true,
            ],
        ];

        foreach ($schedules as $entry) {
            OfficeSchedule::updateOrCreate(
                [
                    'day_range' => $entry['day_range'],
                    'activity_title' => $entry['activity_title'],
                ],
                [
                    'activity_type' => $entry['activity_type'],
                    'time_window' => $entry['time_window'],
                    'notes' => $entry['notes'],
                    'sort_order' => $entry['sort_order'],
                    'is_active' => $entry['is_active'],
                ]
            );
        }

        OfficeSchedule::forgetActiveCache();
    }
}
