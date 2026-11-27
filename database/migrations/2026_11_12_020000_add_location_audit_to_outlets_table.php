<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            // Siapa & kapan titik lokasi terakhir diubah lewat Tagging Map.
            $table->foreignId('location_updated_by')->nullable()->after('longitude')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('location_updated_at')->nullable()->after('location_updated_by');
        });
    }

    public function down(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('location_updated_by');
            $table->dropColumn('location_updated_at');
        });
    }
};
