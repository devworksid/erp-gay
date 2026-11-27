<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // Nilai awal identitas aplikasi (sama dengan SettingService::DEFAULTS & SettingSeeder).
        $now = now();
        DB::table('settings')->insertOrIgnore([
            ['key' => 'app_name', 'value' => 'ERP Global Artha Yasa', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'company_name', 'value' => 'CV Global Artha Yasa', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'app_logo_path', 'value' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
