<?php

namespace App\Services;

use App\Enums\ProductApprovalStatus;
use App\Enums\StockRequestType;
use App\Models\Area;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan input/edit stok oleh Logistik (dipakai form Logistik nanti).
 * Stok TIDAK berubah di sini: baru diterapkan saat Master menyetujui (lihat
 * StockInputApprovalHandler / StockEditApprovalHandler -> StockService).
 *
 * Kesalahan dilempar sebagai ValidationException (field: product_id, area_id, quantity,
 * reason, submitted_by) supaya langsung bisa dipakai form.
 */
class StockRequestService
{
    /** Tambah stok: $qty > 0. */
    public function submitInput(Product $product, Area $area, int $qty, string $reason, User $by, ?UploadedFile $attachment = null): StockRequest
    {
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah stok masuk harus lebih dari 0.']);
        }

        return $this->submit(StockRequestType::Input, $product, $area, $qty, $reason, $by, $attachment);
    }

    /** Koreksi stok ke angka baru: $newQty >= 0 dan berbeda dari stok sekarang. */
    public function submitEdit(Product $product, Area $area, int $newQty, string $reason, User $by, ?UploadedFile $attachment = null): StockRequest
    {
        if ($newQty < 0) {
            throw ValidationException::withMessages(['quantity' => 'Stok baru tidak boleh kurang dari 0.']);
        }

        return $this->submit(StockRequestType::Edit, $product, $area, $newQty, $reason, $by, $attachment);
    }

    /** Stok produk di area saat ini (0 bila belum ada baris stok). */
    public static function currentStock(int $productId, int $areaId, bool $lock = false): int
    {
        return (int) ProductStock::query()
            ->where('product_id', $productId)
            ->where('area_id', $areaId)
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->value('quantity');
    }

    private function submit(StockRequestType $type, Product $product, Area $area, int $qty, string $reason, User $by, ?UploadedFile $attachment): StockRequest
    {
        $reason = trim($reason);
        $errors = array_filter([
            'submitted_by' => $by->isLogistik() ? null : 'Hanya akun Logistik yang bisa mengajukan stok.',
            'product_id' => $product->trashed() || $product->approval_status !== ProductApprovalStatus::Approved || ! $product->is_active
                ? 'Produk harus sudah disetujui dan aktif.' : null,
            'area_id' => $area->is_active ? null : 'Area tidak aktif.',
            'reason' => mb_strlen($reason) < 5 ? 'Alasan wajib diisi (minimal 5 karakter).' : null,
        ]);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $path = $attachment?->store(StockRequest::ATTACHMENT_DIR, 'public');

        try {
            return DB::transaction(function () use ($type, $product, $area, $qty, $reason, $by, $path) {
                // Satu pengajuan menunggu per produk + area + jenis.
                $exists = StockRequest::query()->pending()
                    ->where('type', $type->value)
                    ->where('product_id', $product->id)
                    ->where('area_id', $area->id)
                    ->lockForUpdate()
                    ->exists();
                if ($exists) {
                    throw ValidationException::withMessages([
                        'product_id' => "Masih ada pengajuan {$this->lower($type)} untuk produk ini di area {$area->name} yang menunggu approval.",
                    ]);
                }

                $current = self::currentStock($product->id, $area->id);
                if ($type === StockRequestType::Edit && $qty === $current) {
                    throw ValidationException::withMessages(['quantity' => 'Stok baru sama dengan stok saat ini.']);
                }

                return StockRequest::create([
                    'type' => $type,
                    'product_id' => $product->id,
                    'area_id' => $area->id,
                    'quantity' => $qty,
                    'stock_at_request' => $current,
                    'reason' => $reason,
                    'attachment_path' => $path,
                    'submitted_by' => $by->id,
                ]);
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }
    }

    private function lower(StockRequestType $type): string
    {
        return mb_strtolower($type->label());
    }
}
