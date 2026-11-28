<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pengajuan cuti / sakit / izin (start_date s.d. end_date, inklusif).
 * Diajukan ASM/Sales dan diputuskan atasan (nanti). Hanya yang approved yang
 * memengaruhi status absensi (App\Services\AttendanceStatusService).
 *
 * @property Carbon $start_date
 * @property Carbon $end_date
 */
class LeaveRequest extends Model
{
    /** @use HasFactory<\Database\Factories\LeaveRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'type',
        'start_date',
        'end_date',
        'reason',
        'attachment_path',
        'status',
        'approver_id',
        'decided_at',
        'rejection_note',
        'cancelled_at',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'type' => LeaveType::class,
            'status' => LeaveStatus::class,
            'start_date' => DateOnly::class,
            'end_date' => DateOnly::class,
            'decided_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id')->withTrashed();
    }

    public function scopeApproved(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), LeaveStatus::Approved->value);
    }

    /** Mencakup tanggal (Y-m-d) itu: start_date <= tanggal <= end_date. */
    public function scopeCoveringDate(Builder $query, \DateTimeInterface|string $date): void
    {
        $this->scopeOverlapping($query, $date, $date);
    }

    /** Beririsan dengan rentang tanggal (inklusif). */
    public function scopeOverlapping(Builder $query, \DateTimeInterface|string $from, \DateTimeInterface|string $to): void
    {
        $query->where($query->qualifyColumn('start_date'), '<=', Carbon::parse($to)->toDateString())
            ->where($query->qualifyColumn('end_date'), '>=', Carbon::parse($from)->toDateString());
    }

    public function covers(string $date): bool
    {
        return $this->start_date->toDateString() <= $date && $this->end_date->toDateString() >= $date;
    }

    public function typeLabel(): string
    {
        return $this->type->label();
    }

    public function typeClass(): string
    {
        return $this->type->textClass();
    }

    public function statusLabel(): string
    {
        return $this->status->label();
    }

    public function statusClass(): string
    {
        return $this->status->textClass();
    }
}
