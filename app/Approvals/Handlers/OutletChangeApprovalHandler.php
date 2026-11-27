<?php

namespace App\Approvals\Handlers;

use App\Approvals\ApprovalException;
use App\Approvals\ApprovalItem;
use App\Enums\RequestStatus;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\User;
use App\Services\OutletChangeRequestService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Perubahan data outlet dari ASM/Sales: disetujui -> nilai "new" diterapkan ke outlet
 * (hanya field yang diizinkan di config approvals.outlet_change_fields), applied_at diisi.
 * Koordinat berubah -> location_updated_by/at ikut diisi.
 */
class OutletChangeApprovalHandler extends BaseApprovalHandler
{
    public function key(): string
    {
        return 'outlet_change';
    }

    public function label(): string
    {
        return 'Perubahan data outlet';
    }

    public function query(): Builder
    {
        return OutletChangeRequest::query();
    }

    public function with(): array
    {
        return [
            'outlet' => fn ($q) => $q->select('id', 'code', 'name', 'area_id', 'deleted_at'),
            'outlet.area:id,name',
            'submitter:id,name,role',
            'decider:id,name',
        ];
    }

    public function pendingQuery(array $filters = []): Builder
    {
        return $this->filtered($this->query()->where('outlet_change_requests.status', RequestStatus::Pending->value), $filters)
            ->orderBy('outlet_change_requests.created_at')
            ->orderBy('outlet_change_requests.id');
    }

    public function historyQuery(array $filters = []): Builder
    {
        $status = $this->decidedStatus($filters);

        return $this->filtered($this->whereDecidedHere($this->query()), $filters)
            ->whereIn('outlet_change_requests.status', $status ? [$status] : [RequestStatus::Approved->value, RequestStatus::Rejected->value])
            ->orderByDesc('outlet_change_requests.decided_at')
            ->orderByDesc('outlet_change_requests.id');
    }

    private function filtered(Builder $query, array $filters): Builder
    {
        $q = $this->search($filters);
        $area = $this->area($filters);

        return $query
            ->with($this->with())
            ->when($area !== null, fn (Builder $b) => $b->whereHas('outlet', fn (Builder $o) => $o->where('area_id', $area)))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('outlet_change_requests.reason', 'like', $this->like($q))
                ->orWhereHas('outlet', fn (Builder $o) => $o->where('name', 'like', $this->like($q))->orWhere('code', 'like', $this->like($q)))
                ->orWhereHas('submitter', fn (Builder $u) => $u->where('name', 'like', $this->like($q)))));
    }

    /** @param  OutletChangeRequest  $model */
    public function toItem(Model $model): ApprovalItem
    {
        $pending = $model->isPending();
        $count = count($model->changeSet());

        return new ApprovalItem(
            id: $model->id,
            type: $this->key(),
            typeLabel: $this->label(),
            title: $model->outlet?->name ?? '-',
            summary: ($model->outlet?->name ?? '-').' · '.$count.' data diubah',
            submitter: $model->submitter?->name,
            submitter_role: self::roleLabel($model->submitter),
            area: $model->outlet?->area?->name,
            submitted_at: $this->submittedAt($model),
            status: $model->status->value,
            decided_by: $pending ? null : $model->decider?->name,
            decided_at: $pending ? null : $model->decided_at,
            note: $model->status === RequestStatus::Rejected ? $model->rejection_note : null,
        );
    }

    /** Perubahan outlet oleh ASM/Sales: submitter. */
    public function submitterUser(Model $model): ?User
    {
        return $model->submitter;
    }

    public function submittedAt(Model $model): CarbonInterface
    {
        return $model->created_at;
    }

    /** @param  OutletChangeRequest  $model */
    public function isPending(Model $model): bool
    {
        return $model->isPending();
    }

    public function detailView(): string
    {
        return 'master.approvals.details.outlet-change';
    }

    /**
     * Baris perubahan: label, nilai lama saat diajukan, nilai outlet saat ini, nilai diajukan,
     * dan penanda bila data sudah berubah sejak diajukan.
     *
     * @param  OutletChangeRequest  $model
     */
    public function detailData(Model $model): array
    {
        // Muat ulang outlet LENGKAP (eager load daftar hanya memilih beberapa kolom).
        $outlet = Outlet::withTrashed()->with('area:id,name')->find($model->outlet_id);
        $model->setRelation('outlet', $outlet);
        $rows = [];
        foreach ($model->changeSet() as $field => $change) {
            $current = $outlet ? OutletChangeRequestService::normalize($field, $outlet->getAttribute($field)) : null;
            $rows[] = [
                'field' => $field,
                'label' => OutletChangeRequest::fieldLabel($field),
                'old' => $change['old'] ?? null,
                'current' => $current,
                'new' => $change['new'] ?? null,
                'drifted' => $current !== ($change['old'] ?? null),
            ];
        }

        $value = fn (string $field, string $key) => $model->changeSet()[$field][$key] ?? ($outlet ? OutletChangeRequestService::normalize($field, $outlet->getAttribute($field)) : null);
        $location = $model->changesLocation() ? [
            'old' => ['lat' => $value('latitude', 'old'), 'lng' => $value('longitude', 'old')],
            'new' => ['lat' => $value('latitude', 'new'), 'lng' => $value('longitude', 'new')],
        ] : null;

        return ['rows' => $rows, 'location' => $location];
    }

    /** @param  OutletChangeRequest  $model */
    public function approve(Model $model, User $by): void
    {
        $outlet = Outlet::query()->whereKey($model->outlet_id)->lockForUpdate()->first();
        if (! $outlet) {
            throw new ApprovalException('Outlet sudah dihapus, perubahan tidak bisa diterapkan. Tolak pengajuan ini.');
        }

        $allowed = OutletChangeRequestService::allowedFields();
        $values = [];
        foreach ($model->changeSet() as $field => $change) {
            if (in_array($field, $allowed, true) && array_key_exists('new', (array) $change)) {
                $values[$field] = $change['new'];
            }
        }
        if ($model->changesLocation()) {
            $values['location_updated_by'] = $by->id;
            $values['location_updated_at'] = now();
        }

        $outlet->forceFill($values)->save();

        $model->forceFill([
            'status' => RequestStatus::Approved,
            'decided_by' => $by->id,
            'decided_at' => now(),
            'rejection_note' => null,
            'applied_at' => now(),
        ])->save();
    }

    /** @param  OutletChangeRequest  $model */
    public function reject(Model $model, User $by, string $note): void
    {
        $model->forceFill([
            'status' => RequestStatus::Rejected,
            'decided_by' => $by->id,
            'decided_at' => now(),
            'rejection_note' => $note,
        ])->save();
    }
}
