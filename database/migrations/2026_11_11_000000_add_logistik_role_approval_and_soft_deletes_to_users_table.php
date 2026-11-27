<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alur akun final:
 * - Role baru "logistik".
 * - Approval akun (Sales dibuat ASM, disetujui Master). Akun lama otomatis "approved".
 * - created_by: siapa yang membuat akun (untuk Sales = ASM pembuat).
 * - Soft delete akun (riwayat data tetap tersimpan).
 *
 * Aman untuk data yang sudah ada: hanya menambah nilai enum dan kolom baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Tambah 'logistik' ke enum role (nilai lama tetap sama, default tetap 'sales').
        $this->setRoleEnum(['master', 'asm', 'sales', 'logistik']);

        // 2-3. Kolom approval, pembuat akun, dan soft delete.
        Schema::table('users', function (Blueprint $table) {
            $table->enum('approval_status', ['pending', 'approved', 'rejected'])
                ->default('approved')
                ->after('is_active')
                ->index();
            $table->foreignId('approved_by')->nullable()->after('approval_status')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->text('rejection_note')->nullable()->after('approved_at');
            $table->foreignId('created_by')->nullable()->after('rejection_note')
                ->constrained('users')->nullOnDelete();
            $table->softDeletes();
        });

        // Semua akun yang sudah ada dianggap sudah disetujui.
        DB::table('users')
            ->where(fn ($q) => $q->whereNull('approval_status')->orWhere('approval_status', '!=', 'approved'))
            ->update(['approval_status' => 'approved']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropIndex(['approval_status']);
            $table->dropColumn(['approval_status', 'approved_at', 'rejection_note']);
            $table->dropSoftDeletes();
        });

        // Akun logistik tidak punya padanan di enum lama; ubah dulu ke role lain
        // (atau hapus) sebelum rollback, kalau tidak MySQL akan menolak perubahan ini.
        $this->setRoleEnum(['master', 'asm', 'sales']);
    }

    /**
     * @param  list<string>  $values
     */
    private function setRoleEnum(array $values): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'mariadb') {
            $list = implode(',', array_map(fn ($v) => DB::getPdo()->quote($v), $values));
            DB::statement("ALTER TABLE users MODIFY role ENUM({$list}) NOT NULL DEFAULT 'sales'");

            return;
        }

        // SQLite (testing) & lainnya: biarkan schema builder membangun ulang kolom.
        Schema::table('users', function (Blueprint $table) use ($values) {
            $table->enum('role', $values)->default('sales')->change();
        });
    }
};
