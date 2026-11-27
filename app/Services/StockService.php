<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\Area;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * SATU-SATUNYA cara mengubah stok. Setiap perubahan saldo product_stocks selalu disertai
 * satu baris stock_movements dengan balance_after, di dalam satu transaksi.
 *
 * Dipakai nanti oleh: input stok (Logistik), order, retur, konsinyasi.
 */
class StockService
{
    /**
     * Terapkan mutasi stok.
     *
     * @param  int  $quantity  bertanda: + masuk, - keluar (tidak boleh 0)
     *
     * @throws InsufficientStockException bila saldo akhir akan negatif
     * @throws InvalidArgumentException bila quantity 0
     */
    public function apply(
        Product $product,
        Area $area,
        int $quantity,
        StockMovementType|string $type,
        ?string $notes = null,
        ?Model $reference = null,
        ?User $by = null,
    ): StockMovement {
        if ($quantity === 0) {
            throw new InvalidArgumentException('Jumlah mutasi stok tidak boleh 0.');
        }

        $type = $type instanceof StockMovementType ? $type : StockMovementType::from($type);

        return DB::transaction(function () use ($product, $area, $quantity, $type, $notes, $reference, $by) {
            $stock = $this->lockedStock($product->id, $area->id);
            $balance = $stock->quantity + $quantity;

            if ($balance < 0) {
                throw new InsufficientStockException($product->id, $area->id, $stock->quantity, $quantity);
            }

            $stock->quantity = $balance;
            $stock->save();

            return StockMovement::create([
                'product_id' => $product->id,
                'area_id' => $area->id,
                'type' => $type,
                'quantity' => $quantity,
                'balance_after' => $balance,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'notes' => $notes,
                'created_by' => $by?->id,
            ]);
        });
    }

    /**
     * Baris saldo produk-area dengan lock (dibuat bila belum ada).
     */
    private function lockedStock(int $productId, int $areaId): ProductStock
    {
        $find = fn () => ProductStock::where('product_id', $productId)->where('area_id', $areaId)->lockForUpdate()->first();

        if ($stock = $find()) {
            return $stock;
        }

        try {
            // Savepoint: bila transaksi lain membuat baris yang sama lebih dulu, cukup ambil ulang.
            DB::transaction(fn () => ProductStock::create(['product_id' => $productId, 'area_id' => $areaId, 'quantity' => 0]));
        } catch (UniqueConstraintViolationException) {
            // dibuat transaksi lain
        }

        return $find();
    }
}
