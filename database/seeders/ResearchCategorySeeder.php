<?php

namespace Database\Seeders;

use App\Models\ResearchCategory;
use Illuminate\Database\Seeder;

class ResearchCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            // Course Requirements
            [
                'classification' => 'Course Requirement',
                'name' => 'Undergraduate Thesis',
                'fee' => 300.00,
                'sort_order' => 1,
            ],
            [
                'classification' => 'Course Requirement',
                'name' => 'Graduate Thesis (MA/MS)',
                'fee' => 500.00,
                'sort_order' => 2,
            ],
            [
                'classification' => 'Course Requirement',
                'name' => 'Doctoral Dissertation (PhD/EdD)',
                'fee' => 1000.00,
                'sort_order' => 3,
            ],

            // Funded Research
            [
                'classification' => 'Funded Research',
                'name' => 'Institutionally Funded (WMSU)',
                'fee' => 1500.00,
                'sort_order' => 4,
            ],
            [
                'classification' => 'Funded Research',
                'name' => 'Nationally Funded (DOST / CHED / PCHRD)',
                'fee' => 3000.00,
                'sort_order' => 5,
            ],
            [
                'classification' => 'Funded Research',
                'name' => 'Internationally / Industry Funded',
                'fee' => 5000.00,
                'sort_order' => 6,
            ],

            // External / Independent
            [
                'classification' => 'Other',
                'name' => 'External / Independent Researcher',
                'fee' => 2000.00,
                'sort_order' => 7,
            ],
        ];

        foreach ($categories as $item) {
            ResearchCategory::updateOrCreate(
                [
                    'classification' => $item['classification'],
                    'name' => $item['name'],
                ],
                [
                    'fee' => $item['fee'],
                    'is_active' => true,
                    'sort_order' => $item['sort_order'],
                ]
            );
        }
    }
}
