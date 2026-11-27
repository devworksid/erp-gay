<?php

namespace App\Approvals\Contracts;

use App\Approvals\ApprovalItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu jenis pengajuan di kotak masuk Approval (role master).
 *
 * Menambah jenis baru: buat class yang meng-implement interface ini (biasanya turunan
 * App\Approvals\Handlers\BaseApprovalHandler), buat view detailnya, lalu daftarkan
 * class-nya di config/approvals.php. Kunci transaksi, lock, cek status, audit log, dan
 * cache hitungan menu diurus App\Services\ApprovalInboxService.
 *
 * Filter yang diterima pendingQuery/historyQuery:
 *   area   : ?int    area pengajuan (jenis tanpa area boleh mengembalikan hasil kosong)
 *   q      : string  cari nama pengaju / ringkasan
 *   status : 'approved' | 'rejected' | null (historyQuery saja; null = keduanya)
 */
interface ApprovalHandler
{
    /** Kunci unik, dipakai di URL dan approval_logs.type, mis. "product_sku". */
    public function key(): string;

    /** Nama jenis, mis. "SKU baru". */
    public function label(): string;

    /** Semua subjek jenis ini (status apa pun), untuk halaman tinjau dan lock. */
    public function query(): Builder;

    /** Pengajuan menunggu, urut terlama dulu, sudah eager load relasi untuk toItem(). */
    public function pendingQuery(array $filters = []): Builder;

    /** Pengajuan yang sudah diputuskan lewat Approval, urut keputusan terbaru dulu. */
    public function historyQuery(array $filters = []): Builder;

    /** Relasi yang perlu dimuat agar toItem() tanpa query tambahan. */
    public function with(): array;

    public function toItem(Model $model): ApprovalItem;

    /** Akun pengaju (mis. untuk tombol "Tanyakan ke ASM"), null bila tidak diketahui. */
    public function submitterUser(Model $model): ?User;

    /** Waktu pengajuan (hanya kolom milik model, tanpa relasi). */
    public function submittedAt(Model $model): CarbonInterface;

    public function isPending(Model $model): bool;

    /** Nama view partial detail di halaman tinjau. Menerima $subject dan $item. */
    public function detailView(): string;

    /** Data tambahan untuk view detail (opsional). */
    public function detailData(Model $model): array;

    /** Ubah data subjek saat disetujui (dipanggil di dalam transaksi + lock). */
    public function approve(Model $model, User $by): void;

    /** Ubah data subjek saat ditolak (dipanggil di dalam transaksi + lock). */
    public function reject(Model $model, User $by, string $note): void;
}
