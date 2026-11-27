<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catatan mutasi stok (append-only). quantity bertanda: + masuk, - keluar.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->enum('type', ['stok_masuk', 'penyesuaian', 'order', 'retur', 'konsinyasi_titip', 'konsinyasi_kembali']);
            $table->integer('quantity');
            $table->integer('balance_after');
            $table->nullableMorphs('reference'); // mis. order, retur, konsinyasi (nanti)
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['product_id', 'area_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
