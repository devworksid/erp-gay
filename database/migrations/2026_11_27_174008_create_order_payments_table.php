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
        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique()->comment('Format ORP-YYYYMMDD-0001, berurutan per hari');
            
            // Relasi
            $table->foreignId('order_id')->constrained('orders');
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->foreignId('area_id')->constrained('areas');
            $table->foreignId('created_by')->constrained('users')->comment('ASM yang mencatat pembayaran');
            
            // Payment info
            $table->unsignedBigInteger('amount')->comment('Jumlah yang dibayar (Rupiah)');
            $table->date('paid_at')->comment('Tanggal pembayaran');
            $table->enum('method', ['tunai', 'transfer'])->comment('Metode pembayaran');
            $table->string('proof_path')->nullable()->comment('Path file bukti pembayaran di disk private');
            $table->text('notes')->nullable()->comment('Catatan pembayaran');
            
            $table->timestamps();
            
            // Index untuk performa
            $table->index(['order_id', 'paid_at']);
            $table->index(['outlet_id', 'paid_at']);
            $table->index(['area_id', 'paid_at']);
            $table->index('created_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_payments');
    }
};
