<?php

namespace App\Approvals\Handlers;

use App\Approvals\ApprovalItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Akun Sales baru yang dibuat ASM (users.role = sales, approval_status = pending).
 * Setelah disetujui akun bisa login; ditolak = dikembalikan ke ASM untuk direvisi.
 */
class SalesAccountApprovalHandler extends BaseApprovalHandler
{
    public function key(): string
    {
        return 'sales_account';
    }

    public function label(): string
    {
        return 'Sales baru';
    }

    public function query(): Builder
    {
        return User::query()->where('users.role', User::ROLE_SALES);
    }

    public function with(): array
    {
        return ['area:id,name', 'creator:id,name,role', 'approver:id,name'];
    }

    public function pendingQuery(array $filters = []): Builder
    {
        return $this->filtered($this->query()->where('users.approval_status', User::APPROVAL_PENDING), $filters)
            ->orderBy('users.created_at')
            ->orderBy('users.id');
    }

    public function historyQuery(array $filters = []): Builder
    {
        $status = $this->decidedStatus($filters);

        return $this->filtered($this->whereDecidedHere($this->query()), $filters)
            ->whereIn('users.approval_status', $status ? [$status] : [User::APPROVAL_APPROVED, User::APPROVAL_REJECTED])
            ->orderByDesc('users.approved_at')
            ->orderByDesc('users.id');
    }

    private function filtered(Builder $query, array $filters): Builder
    {
        $q = $this->search($filters);
        $area = $this->area($filters);

        return $query
            ->with($this->with())
            ->when($area !== null, fn (Builder $b) => $b->where('users.area_id', $area))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('users.name', 'like', $this->like($q))
                ->orWhere('users.username', 'like', $this->like(ltrim($q, '@')))
                ->orWhereHas('creator', fn (Builder $c) => $c->where('name', 'like', $this->like($q)))));
    }

    /** @param  User  $model */
    public function toItem(Model $model): ApprovalItem
    {
        return new ApprovalItem(
            id: $model->id,
            type: $this->key(),
            typeLabel: $this->label(),
            title: $model->name,
            summary: implode(' · ', array_filter([$model->name, '@'.$model->username, $model->area?->name])),
            submitter: $model->creator?->name,
            submitter_role: self::roleLabel($model->creator),
            area: $model->area?->name,
            submitted_at: $this->submittedAt($model),
            status: $model->approval_status,
            decided_by: $model->isPendingApproval() ? null : $model->approver?->name,
            decided_at: $model->isPendingApproval() ? null : $model->approved_at,
            note: $model->isRejected() ? $model->rejection_note : null,
        );
    }

    /** Akun Sales dibuat (diajukan) oleh ASM: creator. */
    public function submitterUser(Model $model): ?User
    {
        return $model->creator;
    }

    public function submittedAt(Model $model): CarbonInterface
    {
        return $model->created_at;
    }

    /** @param  User  $model */
    public function isPending(Model $model): bool
    {
        return $model->isPendingApproval();
    }

    public function detailView(): string
    {
        return 'master.approvals.details.sales-account';
    }

    /** @param  User  $model */
    public function detailData(Model $model): array
    {
        $model->loadMissing(['asm:id,name,username']);

        return [];
    }

    /** @param  User  $model */
    public function approve(Model $model, User $by): void
    {
        $model->forceFill([
            'approval_status' => User::APPROVAL_APPROVED,
            'approved_by' => $by->id,
            'approved_at' => now(),
            'rejection_note' => null,
        ])->save();
    }

    /** @param  User  $model */
    public function reject(Model $model, User $by, string $note): void
    {
        $model->forceFill([
            'approval_status' => User::APPROVAL_REJECTED,
            'approved_by' => $by->id, // pemutus (disetujui atau ditolak)
            'approved_at' => now(),
            'rejection_note' => $note,
        ])->save();
    }
}
