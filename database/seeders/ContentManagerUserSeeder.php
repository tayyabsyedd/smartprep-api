<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Dev-only demo login for the institute content manager role:
 * content@smartprep.local / password
 * Change the password before any real deployment.
 */
class ContentManagerUserSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'content@smartprep.local'],
            [
                'name' => 'Content Manager',
                'password' => Hash::make('password'),
                'role' => 'content_manager',
            ]
        );
    }
}
