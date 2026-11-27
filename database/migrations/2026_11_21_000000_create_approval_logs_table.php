<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Audit log keputusan approval (append-only). type = key handler (config/approvals.php).
        Schema::create('approval_logs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 50);
            $table->morphs('subject'); // subject_type, subject_id + index
            $table->enum('action', ['approved', 'rejected']);
            $table->text('note')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_logs');
    }
};
