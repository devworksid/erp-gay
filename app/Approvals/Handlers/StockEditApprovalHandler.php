<?php

namespace App\Approvals\Handlers;

use App\Enums\StockMovementType;
use App\Enums\StockRequestType;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\StockRequestService;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Model;

/**
 * Edit stok dari Logistik: stok diubah ke angka baru yang diajukan.
 * Selisih dihitung dari stok SAAT DISETUJUI (bukan saat diajukan), jadi hasil akhirnya
 * selalu sama dengan angka yang diajukan. Selisih 0 -> disetujui tanpa mutasi.
 */
class StockEditApprovalHandler extends StockRequestApprovalHandler
{
    public function __construct(private readonly StockService $stock) {}

    public function key(): string
    {
        return 'stock_edit';
    }

    protected function requestType(): StockRequestType
    {
        return StockRequestType::Edit;
    }

    protected function summary(StockRequest $request): string
    {
        return implode(' · ', [
            $request->product?->name ?? '-',
            $request->area?->name ?? '-',
            number_format($request->stock_at_request, 0, ',', '.').' → '.number_format($request->quantity, 0, ',', '.'),
        ]);
    }

    public function detailView(): string
    {
        return 'master.approvals.details.stock-edit';
    }

    /** @param  StockRequest  $model */
    public function detailData(Model $model): array
    {
        $data = parent::detailData($model);
        $diff = $model->quantity - $data['current'];
        $final = number_format($model->quantity, 0, ',', '.');

        return $data + [
            'diff' => $diff,
            'changed' => $data['current'] !== $model->stock_at_request,
            'approveConfirm' => $diff === 0
                ? "Stok sudah {$final}, pengajuan disetujui tanpa perubahan stok."
                : 'Stok '.($model->product?->name ?? '').' di '.($model->area?->name ?? '').' akan menjadi '.$final
                    .' (selisih '.($diff > 0 ? '+' : '−').number_format(abs($diff), 0, ',', '.').').',
        ];
    }

    /** @param  StockRequest  $model */
    public function approve(Model $model, User $by): void
    {
        $this->ensureApplicable($model);

        // Stok saat ini dengan lock (dalam transaksi keputusan), selisih ke angka baru.
        $current = StockRequestService::currentStock($model->product_id, $model->area_id, lock: true);
        $diff = $model->quantity - $current;

        $movement = $diff === 0 ? null : $this->stock->apply(
            $model->product,
            $model->area,
            $diff,
            StockMovementType::Penyesuaian,
            'Edit stok disetujui ('.number_format($current, 0, ',', '.').' → '.number_format($model->quantity, 0, ',', '.').'): '.$model->reason,
            $model,
            $by,
        );

        $this->markApproved($model, $by, $movement?->id);
    }
}
