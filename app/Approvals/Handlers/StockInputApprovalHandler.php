<?php

namespace App\Approvals\Handlers;

use App\Enums\StockMovementType;
use App\Enums\StockRequestType;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Model;

/**
 * Input stok dari Logistik: disetujui -> StockService::apply(+qty, stok_masuk, reference = pengajuan).
 */
class StockInputApprovalHandler extends StockRequestApprovalHandler
{
    public function __construct(private readonly StockService $stock) {}

    public function key(): string
    {
        return 'stock_input';
    }

    protected function requestType(): StockRequestType
    {
        return StockRequestType::Input;
    }

    protected function summary(StockRequest $request): string
    {
        return implode(' · ', [
            $request->product?->name ?? '-',
            $request->area?->name ?? '-',
            '+'.self::qty($request->quantity, $request),
        ]);
    }

    public function detailView(): string
    {
        return 'master.approvals.details.stock-input';
    }

    /** @param  StockRequest  $model */
    public function detailData(Model $model): array
    {
        $data = parent::detailData($model);

        return $data + [
            'after' => $data['current'] + $model->quantity,
            'approveConfirm' => 'Stok '.($model->product?->name ?? '').' di '.($model->area?->name ?? '').' akan menjadi '
                .number_format($data['current'] + $model->quantity, 0, ',', '.').'.',
        ];
    }

    /** @param  StockRequest  $model */
    public function approve(Model $model, User $by): void
    {
        $this->ensureApplicable($model);

        $movement = $this->stock->apply(
            $model->product,
            $model->area,
            $model->quantity,
            StockMovementType::StokMasuk,
            'Input stok disetujui: '.$model->reason,
            $model,
            $by,
        );

        $this->markApproved($model, $by, $movement->id);
    }
}
