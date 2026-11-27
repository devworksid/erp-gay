<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->unique()->after('phone');
            $table->string('nickname', 30)->nullable()->after('email');
            $table->foreignId('area_id')->nullable()->after('nickname')
                ->constrained('areas')->nullOnDelete();
            $table->date('joined_at')->nullable()->after('area_id');
            $table->string('position', 50)->nullable()->after('joined_at');
            $table->text('nik')->nullable()->after('position');
            $table->string('nik_hash', 64)->nullable()->unique()->after('nik');
            $table->text('bni_account_number')->nullable()->after('nik_hash');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['area_id']);
            $table->dropUnique(['nik_hash']);
            $table->dropUnique(['email']);
            $table->dropColumn([
                'bni_account_number',
                'nik_hash',
                'nik',
                'position',
                'joined_at',
                'area_id',
                'nickname',
                'email',
            ]);
        });
    }
};

