<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $superAdminRole = Role::where('name', 'super_admin')->first();

        // Keep super admin credentials deterministic for server deployment.
        User::updateOrCreate(
            ['email' => env('SEED_ADMIN_EMAIL', 'superadmin@gmail.com')],
            [
                'name' => 'Super Admin',
                // Override via SEED_ADMIN_PASSWORD before production deploy. Default is for local bootstrap only.
                'password' => Hash::make(env('SEED_ADMIN_PASSWORD', 'super123')),
                'is_super_admin' => true,
                'role_id' => $superAdminRole?->id,
            ]
        );

        $email = env('SEED_ADMIN_EMAIL', 'superadmin@gmail.com');
        $this->command->info('Super admin user created successfully!');
        $this->command->info('Email: '.$email);
        $this->command->warn('Set SEED_ADMIN_PASSWORD in .env before production. Do not keep the local default password.');
    }
}
