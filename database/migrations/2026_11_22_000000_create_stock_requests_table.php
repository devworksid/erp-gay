<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pengajuan input/edit stok dari Logistik. Stok baru berubah setelah disetujui Master
        // (lewat StockService, menghasilkan satu stock_movements).
        Schema::create('stock_requests', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['input', 'edit']);
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            // input: jumlah yang ditambahkan (> 0); edit: angka stok BARU yang diinginkan (>= 0).
            $table->integer('quantity');
            $table->integer('stock_at_request'); // stok produk di area itu saat diajukan
            $table->text('reason');
            $table->string('attachment_path')->nullable(); // mis. foto surat jalan
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('rejection_note')->nullable();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'type']);
            $table->index(['product_id', 'area_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_requests');
    }
};
