<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Atasan (ASM) untuk akun Sales.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'asm_id')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('asm_id')
                ->nullable()
                ->after('role')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('users', 'asm_id')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('asm_id');
        });
    }
};
