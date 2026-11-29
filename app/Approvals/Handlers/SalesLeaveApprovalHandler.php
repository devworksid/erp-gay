<?php

namespace App\Approvals\Handlers;

use App\Approvals\ApprovalItem;
use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AttendanceStatusService;
use App\Services\MasterDashboardService;
use App\Support\AsmScope;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Cuti / sakit / izin milik Sales (leave_requests.status = pending, user.role = sales).
 * Disetujui oleh ASM yang memegang area Sales tersebut (AsmScope, rotasi hari ini).
 * Pengajuan ASM tetap ke Master (AsmLeaveApprovalHandler).
 */
class SalesLeaveApprovalHandler extends BaseApprovalHandler
{
    public function __construct(private readonly User $approver)
    {
    }

    public function key(): string
    {
        return 'sales_leave';
    }

    public function label(): string
    {
        return 'Cuti/Sakit/Izin Sales';
    }

    public function query(): Builder
    {
        // Hanya pengajuan Sales di area ASM ini
        $scope = AsmScope::for($this->approver);
        $salesIds = $scope->salesIds();

        return LeaveRequest::query()
            ->whereIn('user_id', $salesIds);
    }

    public function with(): array
    {
        return [
            'user' => fn ($q) => $q->select('id', 'name', 'username', 'role', 'area_id', 'asm_id', 'deleted_at'),
            'user.area:id,name',
            'approver:id,name',
        ];
    }

    public function pendingQuery(array $filters = []): Builder
    {
        return $this->filtered($this->query()->where('leave_requests.status', LeaveStatus::Pending->value), $filters)
            ->orderBy('leave_requests.created_at')
            ->orderBy('leave_requests.id');
    }

    public function historyQuery(array $filters = []): Builder
    {
        $status = $this->decidedStatus($filters);

        return $this->filtered($this->whereDecidedHere($this->query()), $filters)
            ->whereIn('leave_requests.status', $status ? [$status] : [LeaveStatus::Approved->value, LeaveStatus::Rejected->value])
            ->orderByDesc('leave_requests.decided_at')
            ->orderByDesc('leave_requests.id');
    }

    private function filtered(Builder $query, array $filters): Builder
    {
        $q = $this->search($filters);
        $area = $this->area($filters);

        return $query
            ->with($this->with())
            ->when($area !== null, fn (Builder $b) => $b->whereHas('user', fn (Builder $u) => $u->where('area_id', $area)))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('leave_requests.reason', 'like', $this->like($q))
                ->orWhere('leave_requests.type', 'like', $this->like($q))
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $this->like($q)))));
    }

    /** @param  LeaveRequest  $model */
    public function toItem(Model $model): ApprovalItem
    {
        $pending = $model->status === LeaveStatus::Pending;

        return new ApprovalItem(
            id: $model->id,
            type: $this->key(),
            typeLabel: $this->label(),
            title: $model->type->label().' · '.($model->user?->name ?? '-'),
            summary: $model->type->label().' · '.MasterDashboardService::rangeLabel($model->start_date, $model->end_date),
            submitter: $model->user?->name,
            submitter_role: self::roleLabel($model->user),
            area: $model->user?->area?->name,
            submitted_at: $this->submittedAt($model),
            status: $model->status->value,
            decided_by: $pending ? null : $model->approver?->name,
            decided_at: $pending ? null : $model->decided_at,
            note: $model->status === LeaveStatus::Rejected ? $model->rejection_note : null,
        );
    }

    public function submitterUser(Model $model): ?User
    {
        return $model->user;
    }

    public function submittedAt(Model $model): CarbonInterface
    {
        return $model->created_at;
    }

    public function isPending(Model $model): bool
    {
        return $model->status === LeaveStatus::Pending;
    }

    public function detailView(): string
    {
        return 'asm.approvals.details.sales-leave';
    }

    /** @param  LeaveRequest  $model */
    public function detailData(Model $model): array
    {
        $dates = CarbonPeriod::create($model->start_date->toDateString(), $model->end_date->toDateString());
        $workDays = 0;
        $days = 0;
        foreach ($dates as $date) {
            $days++;
            $workDays += AttendanceStatusService::isWorkDay($date->toDateString()) ? 1 : 0;
        }

        $attachment = null;
        if (filled($model->attachment_path) && Storage::disk('private')->exists($model->attachment_path)) {
            $attachment = $model->attachment_path;
        }

        // Info pendukung: pengajuan lain Sales ini dalam 3 bulan terakhir
        $threeMonthsAgo = now()->subMonths(3);
        $recentLeaves = LeaveRequest::query()
            ->where('user_id', $model->user_id)
            ->where('id', '!=', $model->id)
            ->where('created_at', '>=', $threeMonthsAgo)
            ->orderByDesc('start_date')
            ->get(['id', 'type', 'start_date', 'end_date', 'status']);

        // Total hari cuti tahun ini yang sudah disetujui
        $currentYear = now()->year;
        $totalDays = 0;
        $approvedThisYear = LeaveRequest::query()
            ->where('user_id', $model->user_id)
            ->where('status', LeaveStatus::Approved)
            ->whereYear('start_date', $currentYear)
            ->get(['start_date', 'end_date']);

        foreach ($approvedThisYear as $leave) {
            $period = CarbonPeriod::create($leave->start_date->toDateString(), $leave->end_date->toDateString());
            foreach ($period as $date) {
                if (AttendanceStatusService::isWorkDay($date->toDateString())) {
                    $totalDays++;
                }
            }
        }

        return [
            'days' => $days,
            'workDays' => $workDays,
            'attachmentPath' => $attachment,
            'recentLeaves' => $recentLeaves,
            'totalDaysThisYear' => $totalDays,
        ];
    }

    /** @param  LeaveRequest  $model */
    public function approve(Model $model, User $by): void
    {
        // Cek tumpang tindih dengan pengajuan disetujui lain
        $overlap = LeaveRequest::query()
            ->where('user_id', $model->user_id)
            ->where('id', '!=', $model->id)
            ->where('status', LeaveStatus::Approved)
            ->overlapping($model->start_date, $model->end_date)
            ->exists();

        if ($overlap) {
            throw new \RuntimeException('Pengajuan tumpang tindih dengan pengajuan lain yang sudah disetujui.');
        }

        $model->forceFill([
            'status' => LeaveStatus::Approved,
            'approver_id' => $by->id,
            'decided_at' => now(),
            'rejection_note' => null,
        ])->save();
    }

    /** @param  LeaveRequest  $model */
    public function reject(Model $model, User $by, string $note): void
    {
        $model->forceFill([
            'status' => LeaveStatus::Rejected,
            'approver_id' => $by->id,
            'decided_at' => now(),
            'rejection_note' => $note,
        ])->save();
    }
}
