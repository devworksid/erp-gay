<?php

namespace App\Approvals\Handlers;

use App\Approvals\ApprovalItem;
use App\Enums\ProductApprovalStatus;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * SKU baru yang diajukan Logistik (products.approval_status = pending).
 * Produk tidak terikat area: bila filter area dipilih, jenis ini tidak ditampilkan.
 */
class ProductSkuApprovalHandler extends BaseApprovalHandler
{
    public function key(): string
    {
        return 'product_sku';
    }

    public function label(): string
    {
        return 'SKU baru';
    }

    public function query(): Builder
    {
        return Product::query();
    }

    public function with(): array
    {
        return ['creator:id,name,role', 'approver:id,name'];
    }

    public function pendingQuery(array $filters = []): Builder
    {
        return $this->filtered($this->query()->where('products.approval_status', ProductApprovalStatus::Pending->value), $filters)
            ->orderBy('products.created_at')
            ->orderBy('products.id');
    }

    public function historyQuery(array $filters = []): Builder
    {
        $status = $this->decidedStatus($filters);

        return $this->filtered($this->whereDecidedHere($this->query()), $filters)
            ->whereIn('products.approval_status', $status ? [$status] : [ProductApprovalStatus::Approved->value, ProductApprovalStatus::Rejected->value])
            ->orderByDesc('products.approved_at')
            ->orderByDesc('products.id');
    }

    private function filtered(Builder $query, array $filters): Builder
    {
        $q = $this->search($filters);

        return $query
            ->with($this->with())
            ->when($this->area($filters) !== null, fn (Builder $b) => $b->whereRaw('1 = 0'))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('products.name', 'like', $this->like($q))
                ->orWhere('products.sku', 'like', $this->like($q))
                ->orWhereHas('creator', fn (Builder $c) => $c->where('name', 'like', $this->like($q)))));
    }

    /** @param  Product  $model */
    public function toItem(Model $model): ApprovalItem
    {
        $status = $model->approval_status;
        $pending = $status === ProductApprovalStatus::Pending;

        return new ApprovalItem(
            id: $model->id,
            type: $this->key(),
            typeLabel: $this->label(),
            title: $model->name,
            summary: $model->name.' · '.self::rupiah($model->selling_price),
            submitter: $model->creator?->name,
            submitter_role: self::roleLabel($model->creator),
            area: null,
            submitted_at: $this->submittedAt($model),
            status: $status->value,
            decided_by: $pending ? null : $model->approver?->name,
            decided_at: $pending ? null : $model->approved_at,
            note: $status === ProductApprovalStatus::Rejected ? $model->rejection_note : null,
        );
    }

    /** SKU diajukan Logistik: creator. */
    public function submitterUser(Model $model): ?User
    {
        return $model->creator;
    }

    public function submittedAt(Model $model): CarbonInterface
    {
        return $model->created_at;
    }

    /** @param  Product  $model */
    public function isPending(Model $model): bool
    {
        return $model->approval_status === ProductApprovalStatus::Pending;
    }

    public function detailView(): string
    {
        return 'master.approvals.details.product-sku';
    }

    /** @param  Product  $model */
    public function approve(Model $model, User $by): void
    {
        $model->forceFill([
            'approval_status' => ProductApprovalStatus::Approved,
            'approved_by' => $by->id,
            'approved_at' => now(),
            'rejection_note' => null,
        ])->save();
    }

    /** @param  Product  $model */
    public function reject(Model $model, User $by, string $note): void
    {
        $model->forceFill([
            'approval_status' => ProductApprovalStatus::Rejected,
            'approved_by' => $by->id, // pemutus (disetujui atau ditolak)
            'approved_at' => now(),
            'rejection_note' => $note,
        ])->save();
    }
}
