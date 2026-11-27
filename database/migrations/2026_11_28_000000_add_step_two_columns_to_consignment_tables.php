<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Konsinyasi langkah 2 (Lapor terjual, Pembayaran, Retur):
 * - dokumen: alasan retur & nilai kerugian (item rusak).
 * - pembayaran: tautan kunjungan & data pembatalan (sama dengan dokumen).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consignment_documents', function (Blueprint $table) {
            $table->text('reason')->nullable()->after('notes')->comment('Alasan retur (wajib untuk retur)');
            $table->unsignedBigInteger('loss_total')->default(0)->after('total')->comment('Nilai item retur rusak (Rupiah)');
        });

        Schema::table('consignment_payments', function (Blueprint $table) {
            $table->foreignId('visit_id')->nullable()->after('area_id')->constrained('visits');
            $table->foreignId('cancelled_by')->nullable()->after('rejection_note')->constrained('users');
            $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');
            $table->text('cancel_reason')->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('consignment_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('visit_id');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancelled_at', 'cancel_reason']);
        });

        Schema::table('consignment_documents', function (Blueprint $table) {
            $table->dropColumn(['reason', 'loss_total']);
        });
    }
};
