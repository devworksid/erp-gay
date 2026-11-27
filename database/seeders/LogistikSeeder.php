<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class LogistikSeeder extends Seeder
{
    /**
     * Buat (atau perbarui) satu akun dengan role logistik.
     * Aman dijalankan berulang kali karena memakai updateOrCreate berdasarkan username.
     * Kolom lain di tabel users (phone, NIK, dst.) nullable, jadi tidak diisi.
     */
    public function run(): void
    {
        $masterId = User::where('username', 'master')->value('id');

        User::updateOrCreate(
            ['username' => 'logistik'],
            [
                'name' => 'Staff Logistik',
                'nickname' => 'Logistik',
                'password' => Hash::make('password'),
                'role' => User::ROLE_LOGISTIK,
                'position' => 'Staff Logistik',
                'is_active' => true,
                'approval_status' => User::APPROVAL_APPROVED,
                'approved_at' => now(),
                'approved_by' => $masterId,
                'created_by' => $masterId,
                'joined_at' => today(),
            ],
        );
    }
}
