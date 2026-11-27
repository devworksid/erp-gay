<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            // Status keterlambatan check-in (dihitung saat absen masuk berdasarkan jam masuk + toleransi).
            // Null bila belum check-in. Tidak dihitung ulang bila pengaturan jam masuk berubah.
            $table->enum('check_in_status', ['tepat_waktu', 'terlambat'])->nullable()->after('check_in_photo_path');
            // Jumlah menit terlambat (0 = tepat waktu, >0 = terlambat x menit).
            // Null bila belum check-in atau check-in di hari libur.
            $table->unsignedInteger('late_minutes')->nullable()->after('check_in_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['check_in_status', 'late_minutes']);
        });
    }
};
