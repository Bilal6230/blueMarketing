<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            // Never elevate an existing ordinary account or reset credentials on rerun.
            if (User::role('superadmin')->where('status_id', 1)->exists()) {
                return;
            }
            if (User::withTrashed()->exists()) {
                throw new \RuntimeException('Existing users found without an active superadmin role assignment. Resolve bootstrap manually.');
            }

            $email = trim((string) config('bootstrap_admin.email'));
            $password = (string) config('bootstrap_admin.password');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || strlen($password) > 72) {
                throw new \RuntimeException('Set BLUEPOS_BOOTSTRAP_ADMIN_EMAIL and BLUEPOS_BOOTSTRAP_ADMIN_PASSWORD (8–72 bytes) before initial seeding.');
            }
            $user = User::create([
                'name' => 'Superadmin',
                'email' => $email,
                'avatar' => 'avatar/img_avatar.png',
                'status_id' => 1,
                'project_id' => null,
                'password' => Hash::make($password),
            ]);
            $user->assignRole('superadmin');
        });
    }
}
