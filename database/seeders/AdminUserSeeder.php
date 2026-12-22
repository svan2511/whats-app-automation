<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    /**
     * Create or update the admin user from the configured credentials.
     */
    public function run(): void
    {
        $email = (string) config('admin.email');
        $password = (string) config('admin.password');

        if ($email === '' || $password === '') {
            $this->command?->warn('Skipping AdminUserSeeder: ADMIN_EMAIL and ADMIN_PASSWORD must be configured.');

            return;
        }

        User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => (string) config('admin.name'),
                'password' => $password,
            ],
        );
    }
}
