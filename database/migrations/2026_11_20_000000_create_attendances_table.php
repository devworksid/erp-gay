<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Absensi harian ASM (masuk/pulang) & Sales (pagi/sore). Satu baris per user per tanggal.
        // Status (Hadir/Terlambat/...) tidak disimpan: dihitung App\Services\AttendanceStatusService.
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('date'); // tanggal kerja (WIB)
            $table->foreignId('area_id')->nullable()->constrained('areas')->nullOnDelete();

            $table->timestamp('check_in_at')->nullable();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 10, 7)->nullable();
            $table->string('check_in_photo_path')->nullable();

            $table->timestamp('check_out_at')->nullable();
            $table->decimal('check_out_latitude', 10, 7)->nullable();
            $table->decimal('check_out_longitude', 10, 7)->nullable();
            $table->string('check_out_photo_path')->nullable();

            $table->text('notes')->nullable();

            // Verifikasi laporan absen oleh ASM (nanti).
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();

            $table->timestamps();

            $table->unique(['user_id', 'date']);
            $table->index(['date', 'area_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
