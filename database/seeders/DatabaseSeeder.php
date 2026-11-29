<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->create([
            'name' => 'المشرف',
            'username' => 'Admin',
            'password' => env('ADMIN_BOOTSTRAP_PASSWORD') ?: 'ChangeMe!Local',
            'is_admin' => true,
        ]);
    }
}
