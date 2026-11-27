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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique()->comment('Format SO-YYYYMMDD-0001, berurutan per hari');
            
            // Relasi
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->foreignId('area_id')->constrained('areas');
            $table->foreignId('visit_id')->nullable()->constrained('visits');
            $table->foreignId('created_by')->constrained('users');
            
            // Order info
            $table->enum('source', ['kunjungan', 'manual'])->comment('kunjungan: Take Order, manual: Order tanpa kunjungan');
            $table->date('order_date')->comment('Tanggal order (default hari ini)');
            $table->enum('status', ['menunggu_verifikasi', 'terverifikasi', 'ditolak', 'dibatalkan'])->default('menunggu_verifikasi');
            
            // Financial
            $table->unsignedBigInteger('subtotal')->default(0)->comment('Total sebelum diskon/pajak (Rupiah)');
            $table->unsignedBigInteger('total')->default(0)->comment('Total akhir (Rupiah)');
            $table->text('notes')->nullable()->comment('Catatan order');
            
            // Verifikasi
            $table->foreignId('verified_by')->nullable()->constrained('users');
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_note')->nullable()->comment('Alasan penolakan');
            
            // Pembatalan
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            
            // Payment (untuk modul Kasir nanti)
            $table->enum('payment_status', ['belum_bayar', 'sebagian', 'lunas'])->default('belum_bayar');
            $table->unsignedBigInteger('paid_amount')->default(0)->comment('Jumlah yang sudah dibayar (Rupiah)');
            
            $table->timestamps();
            
            // Index untuk performa
            $table->index(['order_date', 'area_id']);
            $table->index(['outlet_id', 'status']);
            $table->index(['created_by', 'order_date']);
            $table->index('status');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->onDelete('cascade');
            $table->foreignId('product_id')->constrained('products');
            
            // Item detail (snapshot saat order dibuat)
            $table->unsignedInteger('quantity')->comment('Jumlah unit yang dipesan');
            $table->string('unit', 20)->comment('Snapshot satuan produk saat order');
            $table->unsignedBigInteger('unit_price')->comment('Snapshot harga jual per unit (Rupiah)');
            $table->unsignedBigInteger('line_total')->comment('Total baris = quantity * unit_price');
            
            $table->timestamps();
            
            // Satu produk hanya bisa muncul sekali per order
            $table->unique(['order_id', 'product_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
