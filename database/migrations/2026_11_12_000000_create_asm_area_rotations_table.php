<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rotasi area ASM: satu ASM memegang satu area dalam periode start_date s/d end_date
 * (end_date kosong = berjalan tanpa batas). Status (terjadwal/berjalan/selesai) dihitung
 * dari tanggal, tidak disimpan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asm_area_rotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asm_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['area_id', 'start_date', 'end_date']);
            $table->index(['asm_id', 'start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asm_area_rotations');
    }
};
