<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MasterSeeder extends Seeder
{
    /**
     * Buat (atau perbarui) satu akun dengan role master.
     * Aman dijalankan berulang kali karena memakai updateOrCreate berdasarkan username.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['username' => 'master'],
            [
                'name' => 'Master',
                'password' => Hash::make('password'),
                'role' => 'master',
                'is_active' => true,
            ],
        );
    }
}
