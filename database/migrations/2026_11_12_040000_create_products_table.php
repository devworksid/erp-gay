<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SKU diajukan Logistik, berlaku setelah disetujui Master.
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 50)->unique(); // otomatis PRD-0001 bila kosong
            $table->string('name', 150);
            $table->string('category', 50)->nullable();
            $table->enum('unit', ['pcs', 'pak', 'dus', 'botol', 'renteng', 'karton'])->default('pcs');
            $table->unsignedInteger('unit_content')->nullable(); // mis. 24 = isi 24 pcs per dus
            $table->string('barcode', 50)->nullable();
            $table->unsignedBigInteger('selling_price')->default(0); // Rupiah
            $table->unsignedInteger('min_stock')->default(0); // batas "menipis" per area
            $table->text('description')->nullable();
            $table->string('photo_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->enum('approval_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('category');
            $table->index('approval_status');
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
