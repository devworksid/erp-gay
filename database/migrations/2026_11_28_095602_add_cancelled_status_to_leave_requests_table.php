<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        
        if ($driver === 'mysql') {
            // MySQL: ubah kolom ENUM ke VARCHAR untuk support 'cancelled'
            DB::statement("ALTER TABLE leave_requests MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'pending'");
            
            // Tambah kolom cancelled_at
            Schema::table('leave_requests', function (Blueprint $table) {
                $table->timestamp('cancelled_at')->nullable()->after('decided_at');
            });
        } elseif ($driver === 'sqlite') {
            // SQLite: tidak support ALTER COLUMN, harus recreate table
            // Backup data
            $records = DB::table('leave_requests')->get();
            
            // Drop table lama
            Schema::dropIfExists('leave_requests');
            
            // Recreate dengan status VARCHAR
            Schema::create('leave_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                $table->enum('type', ['cuti', 'sakit', 'izin']);
                $table->date('start_date');
                $table->date('end_date');
                $table->text('reason');
                $table->string('attachment_path')->nullable();
                $table->string('status', 20)->default('pending'); // VARCHAR instead of ENUM
                $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('rejection_note')->nullable();
                $table->timestamp('cancelled_at')->nullable(); // Kolom baru
                $table->timestamps();

                $table->index(['user_id', 'start_date', 'end_date']);
                $table->index('status');
            });
            
            // Restore data
            foreach ($records as $record) {
                DB::table('leave_requests')->insert((array) $record);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::connection()->getDriverName();
        
        if ($driver === 'mysql') {
            Schema::table('leave_requests', function (Blueprint $table) {
                $table->dropColumn('cancelled_at');
            });
            
            // Kembalikan ke ENUM (hanya 3 status awal)
            DB::statement("ALTER TABLE leave_requests MODIFY COLUMN status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending'");
        } elseif ($driver === 'sqlite') {
            // Backup data
            $records = DB::table('leave_requests')->get();
            
            // Drop table
            Schema::dropIfExists('leave_requests');
            
            // Recreate dengan struktur asli
            Schema::create('leave_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                $table->enum('type', ['cuti', 'sakit', 'izin']);
                $table->date('start_date');
                $table->date('end_date');
                $table->text('reason');
                $table->string('attachment_path')->nullable();
                $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
                $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('rejection_note')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'start_date', 'end_date']);
                $table->index('status');
            });
            
            // Restore data (without cancelled_at)
            foreach ($records as $record) {
                $recordArray = (array) $record;
                unset($recordArray['cancelled_at']);
                DB::table('leave_requests')->insert($recordArray);
            }
        }
    }
};
