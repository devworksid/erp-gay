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
        Schema::create('consignment_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedInteger('quantity')->default(0)->comment('Sisa barang titipan di outlet');
            $table->unsignedBigInteger('unit_price')->default(0)->comment('Harga titip terakhir (Rupiah)');
            $table->timestamp('last_titip_at')->nullable()->comment('Titipan terakhir ke outlet ini');
            $table->timestamps();

            $table->unique(['outlet_id', 'product_id']);
        });

        Schema::create('consignment_documents', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique()->comment('KSG-/KSL-/KSR-YYYYMMDD-0001');
            $table->enum('type', ['titip', 'lapor', 'retur'])->comment('Jenis dokumen konsinyasi');
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->foreignId('area_id')->constrained('areas');
            $table->foreignId('visit_id')->nullable()->constrained('visits');
            $table->foreignId('created_by')->constrained('users');
            $table->date('document_date')->comment('Tanggal dokumen');
            $table->enum('status', ['menunggu_validasi', 'tervalidasi', 'ditolak', 'dibatalkan'])->default('menunggu_validasi');
            $table->unsignedBigInteger('total')->default(0)->comment('Nilai dokumen (Rupiah)');
            $table->text('notes')->nullable();

            $table->foreignId('validated_by')->nullable()->constrained('users');
            $table->timestamp('validated_at')->nullable();
            $table->text('rejection_note')->nullable();

            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();

            $table->timestamps();

            $table->index(['type', 'status']);
            $table->index(['outlet_id', 'document_date']);
            $table->index(['area_id', 'document_date']);
        });

        Schema::create('consignment_document_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('consignment_documents')->onDelete('cascade');
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price')->comment('Snapshot harga titip per unit (Rupiah)');
            $table->unsignedBigInteger('line_total')->comment('quantity × unit_price');
            $table->enum('condition', ['baik', 'rusak'])->nullable()->comment('Hanya dipakai untuk retur');
            $table->timestamps();

            $table->unique(['document_id', 'product_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('consignment_document_items');
        Schema::dropIfExists('consignment_documents');
        Schema::dropIfExists('consignment_stocks');
    }
};
