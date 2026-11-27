<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Message Box internal: percakapan berbentuk tiket antara tim Master dan satu ASM.
        Schema::create('message_threads', function (Blueprint $table) {
            $table->id();
            $table->string('subject', 150);
            $table->enum('category', ['perubahan_data', 'approval_tertahan', 'revisi_laporan', 'lainnya']);
            $table->enum('status', ['open', 'closed'])->default('open');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('asm_id')->constrained('users')->restrictOnDelete(); // ASM yang terlibat
            $table->nullableMorphs('related'); // item terkait (pengajuan approval, outlet, task)
            $table->timestamp('last_message_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['asm_id', 'status']);
            $table->index('last_message_at');
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('message_threads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['thread_id', 'created_at']);
        });

        // Lampiran di disk PRIVATE (storage/app/private/messages), diunduh lewat route terproteksi.
        Schema::create('message_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('messages')->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size'); // byte
            $table->timestamp('created_at')->nullable();
        });

        // Penanda baca per pengguna per percakapan.
        Schema::create('message_thread_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('message_threads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_read_at')->nullable();

            $table->unique(['thread_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_thread_reads');
        Schema::dropIfExists('message_attachments');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('message_threads');
    }
};
