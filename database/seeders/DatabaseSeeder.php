<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Satu-satunya akun awal: master. Segera ganti password setelah login pertama.
        $this->call(MasterSeeder::class);
        // Akun contoh Logistik (username "logistik"); ganti password setelah login pertama.
        $this->call(LogistikSeeder::class);
        $this->call(AreaSeeder::class);
        $this->call(SettingSeeder::class);
    }
}
