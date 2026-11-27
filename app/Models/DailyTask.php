<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\DailyTaskStatus;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Task kunjungan harian: satu sales mengunjungi satu outlet pada satu tanggal.
 * Dibuat ASM untuk sales di areanya (fitur pembuatan menyusul). Area task = area outlet.
 *
 * "Hari ini" mengikuti WIB (AsmAreaRotation::today()), sama dengan rotasi ASM.
 *
 * @property Carbon $task_date
 */
class DailyTask extends Model
{
    /** @use HasFactory<\Database\Factories\DailyTaskFactory> */
    use HasFactory;

    protected $fillable = [
        'task_date',
        'area_id',
        'outlet_id',
        'sales_id',
        'asm_id',
        'sequence',
        'status',
        'notes',
        'checked_in_at',
        'completed_at',
        'cancelled_reason',
        'created_by',
    ];

    protected $attributes = [
        'status' => 'dijadwalkan',
    ];

    protected function casts(): array
    {
        return [
            'task_date' => DateOnly::class, // tanggal saja, disimpan "Y-m-d"
            'status' => DailyTaskStatus::class,
            'sequence' => 'integer',
            'checked_in_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public static function today(): string
    {
        return AsmAreaRotation::today();
    }

    /** Tanggal apa pun -> "Y-m-d". */
    public static function dateString(DateTimeInterface|string $date): string
    {
        return Carbon::parse($date)->toDateString();
    }

    // ------------------------------------------------------------------
    // Relasi
    // ------------------------------------------------------------------

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class)->withTrashed();
    }

    public function sales(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_id')->withTrashed();
    }

    public function asm(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asm_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * Kunjungan tertaut (visits.daily_task_id): yang terbaru dan tidak dibatalkan.
     * Kunjungan batal mengembalikan task ke dijadwalkan, jadi tidak ditampilkan.
     */
    public function visit(): HasOne
    {
        return $this->hasOne(Visit::class, 'daily_task_id')->ofMany(
            ['id' => 'max'],
            fn (Builder $q) => $q->where('visits.status', '!=', \App\Enums\VisitStatus::Dibatalkan->value),
        );
    }

    // ------------------------------------------------------------------
    // Status efektif (termasuk "terlewat" yang dihitung)
    // ------------------------------------------------------------------

    // Accessor gaya get...Attribute (bukan Attribute::get) karena nama method
    // effectiveStatus() dipakai oleh scope effectiveStatus($status).

    /** effective_status: status tersimpan, atau Terlewat bila dijadwalkan & tanggal sudah lewat. */
    public function getEffectiveStatusAttribute(): ?DailyTaskStatus
    {
        return $this->status && $this->task_date
            ? DailyTaskStatus::effective($this->status, $this->task_date->toDateString(), self::today())
            : $this->status;
    }

    public function getEffectiveStatusLabelAttribute(): string
    {
        return $this->effective_status?->label() ?? '-';
    }

    // ------------------------------------------------------------------
    // Scope
    // ------------------------------------------------------------------

    public function scopeOnDate(Builder $query, DateTimeInterface|string $date): void
    {
        $query->where($query->qualifyColumn('task_date'), self::dateString($date));
    }

    public function scopeInArea(Builder $query, int|string $areaId): void
    {
        $query->where($query->qualifyColumn('area_id'), $areaId);
    }

    public function scopeForSales(Builder $query, int|string $salesId): void
    {
        $query->where($query->qualifyColumn('sales_id'), $salesId);
    }

    public function scopeForAsm(Builder $query, int|string $asmId): void
    {
        $query->where($query->qualifyColumn('asm_id'), $asmId);
    }

    /**
     * Filter status efektif. "terlewat" = dijadwalkan dan tanggal < hari ini;
     * "dijadwalkan" hanya yang tanggalnya hari ini atau nanti.
     */
    public function scopeEffectiveStatus(Builder $query, DailyTaskStatus|string $status): void
    {
        $status = $status instanceof DailyTaskStatus ? $status : DailyTaskStatus::from($status);
        $today = self::today();
        $column = $query->qualifyColumn('status');
        $date = $query->qualifyColumn('task_date');

        match ($status) {
            DailyTaskStatus::Terlewat => $query->where($column, DailyTaskStatus::Dijadwalkan->value)->where($date, '<', $today),
            DailyTaskStatus::Dijadwalkan => $query->where($column, DailyTaskStatus::Dijadwalkan->value)->where($date, '>=', $today),
            default => $query->where($column, $status->value),
        };
    }
}
