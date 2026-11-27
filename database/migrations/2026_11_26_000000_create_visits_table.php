<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kunjungan outlet (check-in -> laporan -> selesai). Dipakai ASM dan nanti Sales.
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete(); // ASM / sales yang berkunjung
            $table->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $table->foreignId('daily_task_id')->nullable()->constrained('daily_tasks')->nullOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete(); // = area outlet saat check-in
            $table->enum('status', ['berjalan', 'selesai', 'dibatalkan'])->default('berjalan');

            $table->timestamp('check_in_at'); // jam server
            $table->decimal('check_in_latitude', 10, 7);
            $table->decimal('check_in_longitude', 10, 7);
            $table->decimal('check_in_accuracy', 8, 1); // meter
            $table->decimal('check_in_distance', 10, 1)->nullable(); // meter dari titik outlet
            $table->string('check_in_photo_path');
            $table->boolean('outside_radius')->default(false);
            $table->boolean('no_outlet_location')->default(false);

            $table->timestamp('check_out_at')->nullable();
            $table->decimal('check_out_latitude', 10, 7)->nullable();
            $table->decimal('check_out_longitude', 10, 7)->nullable();

            $table->enum('result', ['ada_order', 'tidak_order', 'toko_tutup', 'pemilik_tidak_ada', 'lainnya'])->nullable();
            $table->text('notes')->nullable();
            $table->string('cancel_reason')->nullable(); // alasan pembatalan (mis. salah outlet)
            $table->timestamps();

            $table->index(['user_id', 'check_in_at']);
            $table->index(['outlet_id', 'check_in_at']);
            $table->index('status');
        });

        Schema::create('visit_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained('visits')->cascadeOnDelete();
            $table->string('path');
            $table->enum('type', ['tambahan'])->default('tambahan');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_photos');
        Schema::dropIfExists('visits');
    }
};
