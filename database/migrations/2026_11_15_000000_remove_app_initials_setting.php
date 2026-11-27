<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan "Singkatan logo" (app_initials) dihapus: inisial kini dihitung otomatis
 * dari nama aplikasi (SettingService::appInitials()).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'app_initials')->delete();
        Cache::forget('settings.all');
    }

    public function down(): void
    {
        $now = now();
        DB::table('settings')->insertOrIgnore([
            'key' => 'app_initials', 'value' => 'GA', 'created_at' => $now, 'updated_at' => $now,
        ]);
        Cache::forget('settings.all');
    }
};
