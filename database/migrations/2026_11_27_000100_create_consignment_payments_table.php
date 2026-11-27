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
        Schema::create('consignment_payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique()->comment('KSP-YYYYMMDD-0001');
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->foreignId('area_id')->constrained('areas');
            $table->foreignId('created_by')->constrained('users');
            $table->unsignedBigInteger('amount')->comment('Jumlah bayar (Rupiah)');
            $table->date('paid_at')->comment('Tanggal bayar');
            $table->enum('method', ['tunai', 'transfer']);
            $table->string('proof_path')->nullable()->comment('Bukti nota di disk privat');
            $table->text('notes')->nullable();
            $table->enum('status', ['menunggu_validasi', 'tervalidasi', 'ditolak', 'dibatalkan'])->default('menunggu_validasi');

            $table->foreignId('validated_by')->nullable()->constrained('users');
            $table->timestamp('validated_at')->nullable();
            $table->text('rejection_note')->nullable();

            $table->timestamps();

            $table->index(['outlet_id', 'paid_at']);
            $table->index(['area_id', 'paid_at']);
            $table->index(['status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('consignment_payments');
    }
};
