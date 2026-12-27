<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AcademicStructureSeeder::class,
            ResearchCategorySeeder::class,
            DocumentRequirementSeeder::class,
            CmsContentSeeder::class,
            OfficeScheduleSeeder::class,
            DefaultUsersSeeder::class,
        ]);
    }
}
