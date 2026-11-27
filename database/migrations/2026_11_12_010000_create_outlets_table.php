<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlets', function (Blueprint $table) {
            $table->id();
            // Format OUT-0001, diisi otomatis oleh model (event creating), tidak bisa diubah.
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->string('owner_name', 100)->nullable();
            $table->string('phone', 20)->nullable(); // WhatsApp pemilik
            $table->enum('type', ['toko', 'warung', 'minimarket', 'agen', 'lainnya'])->default('toko');
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->text('address');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            // EC (Effective Call) = noo + roo, tidak disimpan.
            $table->enum('order_status', ['belum_order', 'noo', 'roo'])->default('belum_order');
            $table->unsignedInteger('order_count')->default(0);
            $table->timestamp('first_order_at')->nullable();
            $table->timestamp('last_order_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->string('photo_path')->nullable(); // foto tampak depan toko
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('area_id');
            $table->index('order_status');
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlets');
    }
};
