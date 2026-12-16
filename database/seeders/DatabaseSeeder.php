<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AdminUserSeeder::class,
            ContentManagerUserSeeder::class,
            RosterSeeder::class,
            DemoUsersSeeder::class,
            ContentSeeder::class,
            IeltsReadingTestSeeder::class,
            TutorSeeder::class,
        ]);
    }
}
