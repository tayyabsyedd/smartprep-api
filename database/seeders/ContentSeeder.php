<?php

namespace Database\Seeders;

use App\Models\Module;
use App\Models\Subject;
use Illuminate\Database\Seeder;

/**
 * SmartPrep is IELTS-only (client decision, 2026-12-15): one subject
 * (IELTS Academic) with the four IELTS modules. Real tests/questions are
 * added by the client through the admin panel; seeding is dev-only.
 */
class ContentSeeder extends Seeder
{
    public function run(): void
    {
        $subject = Subject::firstOrCreate(
            ['slug' => 'ielts-academic'],
            ['name' => 'IELTS Academic', 'sort_order' => 1]
        );

        $modules = [
            ['name' => 'Listening Module', 'description' => 'IELTS Academic Listening practice tests.', 'sort_order' => 1],
            ['name' => 'Reading Module', 'description' => 'IELTS Academic Reading practice tests.', 'sort_order' => 2],
            ['name' => 'Writing Module', 'description' => 'IELTS Academic Writing practice tests.', 'sort_order' => 3],
            ['name' => 'Speaking Module', 'description' => 'IELTS Academic Speaking practice tests.', 'sort_order' => 4],
        ];

        foreach ($modules as $module) {
            Module::firstOrCreate(
                ['subject_id' => $subject->id, 'name' => $module['name']],
                ['description' => $module['description'], 'sort_order' => $module['sort_order']]
            );
        }
    }
}
