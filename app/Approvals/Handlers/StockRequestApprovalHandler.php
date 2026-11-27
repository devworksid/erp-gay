<?php

namespace App\Approvals\Handlers;

use App\Approvals\ApprovalException;
use App\Approvals\ApprovalItem;
use App\Enums\RequestStatus;
use App\Enums\StockRequestType;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\StockRequestService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Dasar pengajuan stok dari Logistik (input & edit). Subclass menentukan jenis, ringkasan,
 * dan cara menerapkan stok saat disetujui (selalu lewat StockService).
 */
abstract class StockRequestApprovalHandler extends BaseApprovalHandler
{
    abstract protected function requestType(): StockRequestType;

    public function label(): string
    {
        return $this->requestType()->label();
    }

    public function query(): Builder
    {
        return StockRequest::query()->where('stock_requests.type', $this->requestType()->value);
    }

    public function with(): array
    {
        return [
            'product' => fn ($q) => $q->select('id', 'sku', 'name', 'unit', 'unit_content', 'is_active', 'approval_status', 'deleted_at'),
            'area:id,name',
            'submitter:id,name,role',
            'decider:id,name',
        ];
    }

    public function pendingQuery(array $filters = []): Builder
    {
        return $this->filtered($this->query()->where('stock_requests.status', RequestStatus::Pending->value), $filters)
            ->orderBy('stock_requests.created_at')
            ->orderBy('stock_requests.id');
    }

    public function historyQuery(array $filters = []): Builder
    {
        $status = $this->decidedStatus($filters);

        return $this->filtered($this->whereDecidedHere($this->query()), $filters)
            ->whereIn('stock_requests.status', $status ? [$status] : [RequestStatus::Approved->value, RequestStatus::Rejected->value])
            ->orderByDesc('stock_requests.decided_at')
            ->orderByDesc('stock_requests.id');
    }

    private function filtered(Builder $query, array $filters): Builder
    {
        $q = $this->search($filters);
        $area = $this->area($filters);

        return $query
            ->with($this->with())
            ->when($area !== null, fn (Builder $b) => $b->where('stock_requests.area_id', $area))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('stock_requests.reason', 'like', $this->like($q))
                ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', $this->like($q))->orWhere('sku', 'like', $this->like($q)))
                ->orWhereHas('submitter', fn (Builder $u) => $u->where('name', 'like', $this->like($q)))));
    }

    /** @param  StockRequest  $model */
    public function toItem(Model $model): ApprovalItem
    {
        $pending = $model->isPending();

        return new ApprovalItem(
            id: $model->id,
            type: $this->key(),
            typeLabel: $this->label(),
            title: $model->product?->name ?? '-',
            summary: $this->summary($model),
            submitter: $model->submitter?->name,
            submitter_role: self::roleLabel($model->submitter),
            area: $model->area?->name,
            submitted_at: $this->submittedAt($model),
            status: $model->status->value,
            decided_by: $pending ? null : $model->decider?->name,
            decided_at: $pending ? null : $model->decided_at,
            note: $model->status === RequestStatus::Rejected ? $model->rejection_note : null,
        );
    }

    abstract protected function summary(StockRequest $request): string;

    /** Pengajuan stok oleh Logistik: submitter. */
    public function submitterUser(Model $model): ?User
    {
        return $model->submitter;
    }

    public function submittedAt(Model $model): CarbonInterface
    {
        return $model->created_at;
    }

    /** @param  StockRequest  $model */
    public function isPending(Model $model): bool
    {
        return $model->isPending();
    }

    /** @param  StockRequest  $model */
    public function detailData(Model $model): array
    {
        return ['current' => StockRequestService::currentStock($model->product_id, $model->area_id)];
    }

    /** @param  StockRequest  $model */
    public function reject(Model $model, User $by, string $note): void
    {
        $model->forceFill([
            'status' => RequestStatus::Rejected,
            'decided_by' => $by->id,
            'decided_at' => now(),
            'rejection_note' => $note,
        ])->save();
    }

    /** Tandai disetujui (+ mutasi yang tercipta, bila ada). */
    protected function markApproved(StockRequest $request, User $by, ?int $movementId): void
    {
        $request->forceFill([
            'status' => RequestStatus::Approved,
            'decided_by' => $by->id,
            'decided_at' => now(),
            'rejection_note' => null,
            'stock_movement_id' => $movementId,
        ])->save();
    }

    protected function ensureApplicable(StockRequest $request): void
    {
        if (! $request->product || $request->product->trashed()) {
            throw new ApprovalException('Produk sudah dihapus, pengajuan stok tidak bisa disetujui. Tolak pengajuan ini.');
        }
        if (! $request->area) {
            throw new ApprovalException('Area tidak ditemukan, pengajuan stok tidak bisa disetujui.');
        }
    }

    /** "24 dus" / "5 pcs". */
    protected static function qty(int $value, StockRequest $request): string
    {
        return number_format($value, 0, ',', '.').' '.mb_strtolower($request->product?->unit?->label() ?? 'pcs');
    }
}
