<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StagingSeeder extends Seeder
{
    /**
     * Seed required baseline data and one secure account per role for staging.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
        ]);

        $accounts = [
            [
                'role' => 'Admin',
                'username' => 'admin',
                'name' => 'Staging Admin',
                'email' => 'admin@staging.local',
                'env_key' => 'SEED_ADMIN_PASSWORD',
            ],
            [
                'role' => 'Staff',
                'username' => 'staff',
                'name' => 'Staging Staff',
                'email' => 'staff@staging.local',
                'env_key' => 'SEED_STAFF_PASSWORD',
            ],
            [
                'role' => 'Cashier',
                'username' => 'cashier',
                'name' => 'Staging Cashier',
                'email' => 'cashier@staging.local',
                'env_key' => 'SEED_CASHIER_PASSWORD',
            ],
            [
                'role' => 'Customer',
                'username' => 'customer',
                'name' => 'Staging Customer',
                'email' => 'customer@staging.local',
                'env_key' => 'SEED_CUSTOMER_PASSWORD',
            ],
        ];

        $generatedCredentials = [];

        foreach ($accounts as $account) {
            $role = Role::firstOrCreate(['role_name' => $account['role']]);
            $envPassword = env($account['env_key']);
            $password = is_string($envPassword) && $envPassword !== ''
                ? $envPassword
                : Str::password(16);

            User::updateOrCreate(
                ['username' => $account['username']],
                [
                    'name' => $account['name'],
                    'email' => $account['email'],
                    'password' => Hash::make($password),
                    'id_role' => $role->id_role,
                    'status' => 'active',
                ]
            );

            if (! is_string($envPassword) || $envPassword === '') {
                $generatedCredentials[] = [
                    'role' => $account['role'],
                    'username' => $account['username'],
                    'password' => $password,
                ];
            }
        }

        $this->call([
            CategorySeeder::class,
            MejaSeeder::class,
            TaxDiscountSeeder::class,
        ]);

        if ($generatedCredentials !== []) {
            $this->command->warn('Generated random staging passwords (save these now; they will not be shown again):');
            foreach ($generatedCredentials as $cred) {
                $this->command->line(sprintf('  [%s] %s : %s', $cred['role'], $cred['username'], $cred['password']));
            }
        }
    }
}
