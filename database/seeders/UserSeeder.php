<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Pastikan Role Resmi Tersedia
        $adminRole = Role::firstOrCreate(['role_name' => 'Admin']);
        $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
        $customerRole = Role::firstOrCreate(['role_name' => 'Customer']);

        // 2. Akun Resmi Admin / Owner
        //
        // Password TIDAK ikut pencarian/update: akun yang sudah ada harus
        // mempertahankan password yang sudah diganti (misalnya kasir/admin
        // yang ganti password sendiri). Password hanya diinisialisasi saat
        // akun pertama dibuat.
        $admin = $this->upsertUser(
            'admin',
            [
                'name' => 'Admin Berco / Owner',
                'email' => 'admin@bercocafe.com',
                'id_role' => $adminRole->id_role,
                'status' => 'active',
            ],
            (string) env('SEED_ADMIN_PASSWORD', 'Berco-2026-Owner#Change')
        );

        // 3. Set Akun Resmi Kasir (Dery, Robin, Nikita)
        $officialCashiers = [
            [
                'username' => 'dery',
                'name' => 'Dery',
                'email' => 'dery@bercocafe.com',
                'password' => env('SEED_CASHIER_PASSWORD', 'Berco-2026-Kasir#Change'),
            ],
            [
                'username' => 'robin',
                'name' => 'Robin',
                'email' => 'robin@bercocafe.com',
                'password' => env('SEED_CASHIER_PASSWORD', 'Berco-2026-Kasir#Change'),
            ],
            [
                'username' => 'nikita',
                'name' => 'Nikita',
                'email' => 'nikita@bercocafe.com',
                'password' => env('SEED_CASHIER_PASSWORD', 'Berco-2026-Kasir#Change'),
            ],
        ];

        foreach ($officialCashiers as $cashierData) {
            $this->upsertUser(
                $cashierData['username'],
                [
                    'name' => $cashierData['name'],
                    'email' => $cashierData['email'],
                    'id_role' => $cashierRole->id_role,
                    'status' => 'active',
                ],
                $cashierData['password']
            );
        }

        // 4. Akun Pelanggan Resmi (Customer)
        $this->upsertUser(
            'user1',
            [
                'name' => 'Customer One',
                'email' => 'user1@bercocafe.com',
                'id_role' => $customerRole->id_role,
                'status' => 'active',
            ],
            (string) env('SEED_CUSTOMER_PASSWORD', 'Berco-2026-Pelanggan#Change')
        );

        // 5. Hapus Akun Dummy Duplikat Lama dengan aman (Reassign FK relasi agar integritas database tetap terjaga)
        $dummyUsers = User::where(function ($q) {
            $q->where('email', 'like', '%@kasir.com')
                ->orWhere('username', 'like', '%@kasir.com')
                ->orWhereIn('email', ['admin1@email.com', 'staff1@email.com', 'dery@email.com', 'user2@email.com', 'staff_test@bercocafe.com', 'user1@email.com']);
        })->whereNotIn('username', ['admin', 'dery', 'robin', 'nikita', 'user1', 'guest'])->get();

        foreach ($dummyUsers as $dummy) {
            // Reassign orders/shifts jika ada relasi
            DB::table('orders')->where('id_user', $dummy->id_user)->update(['id_user' => $admin->id_user]);
            if (DB::getSchemaBuilder()->hasTable('shifts')) {
                DB::table('shifts')->where('id_user', $dummy->id_user)->update(['id_user' => $admin->id_user]);
            }
            if (DB::getSchemaBuilder()->hasTable('cart_items')) {
                DB::table('cart_items')->where('user_id', $dummy->id_user)->delete();
            }
            if (DB::getSchemaBuilder()->hasTable('reviews')) {
                DB::table('reviews')->where('user_id', $dummy->id_user)->delete();
            }
            if (DB::getSchemaBuilder()->hasTable('favorites')) {
                DB::table('favorites')->where('user_id', $dummy->id_user)->delete();
            }
            if (DB::getSchemaBuilder()->hasTable('password_reset_requests')) {
                DB::table('password_reset_requests')->where('id_user', $dummy->id_user)->delete();
            }

            $dummy->delete();
        }
    }

    /**
     * Simpan atau perbarui profil akun resmi tanpa menyentuh password.
     * Password hanya dihash dan disimpan saat akun pertama dibuat.
     */
    private function upsertUser(string $username, array $profile, string $plainPassword): User
    {
        $user = User::where('username', $username)->first();

        if ($user) {
            $user->update($profile);

            return $user;
        }

        return User::create(['username' => $username] + $profile + ['password' => Hash::make($plainPassword)]);
    }
}
