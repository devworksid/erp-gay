<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu task = satu sales mengunjungi satu outlet pada satu tanggal.
        Schema::create('daily_tasks', function (Blueprint $table) {
            $table->id();
            $table->date('task_date');
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete(); // = area outlet
            $table->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $table->foreignId('sales_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('asm_id')->nullable()->constrained('users')->nullOnDelete(); // ASM penanggung jawab
            $table->unsignedSmallInteger('sequence')->nullable(); // urutan kunjungan dalam hari itu
            // "terlewat" tidak disimpan: dihitung dari status dijadwalkan + tanggal lewat.
            $table->enum('status', ['dijadwalkan', 'berjalan', 'selesai', 'dibatalkan'])->default('dijadwalkan');
            $table->text('notes')->nullable(); // instruksi dari ASM
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('cancelled_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['task_date', 'sales_id', 'outlet_id']);
            $table->index(['task_date', 'area_id']);
            $table->index(['task_date', 'sales_id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_tasks');
    }
};
