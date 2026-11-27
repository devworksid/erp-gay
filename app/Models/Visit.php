<?php

namespace App\Models;

use App\Enums\VisitResult;
use App\Enums\VisitStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kunjungan outlet oleh ASM / sales: check-in (foto + GPS) -> laporan -> selesai.
 * Aturan bisnis di App\Services\VisitService. Foto di disk privat, tampil lewat route terproteksi.
 *
 * @property \Illuminate\Support\Carbon $check_in_at
 * @property \Illuminate\Support\Carbon|null $check_out_at
 */
class Visit extends Model
{
    /** @use HasFactory<\Database\Factories\VisitFactory> */
    use HasFactory;

    public const TIMEZONE = 'Asia/Jakarta';

    /** Kolom ringkas untuk eager load kunjungan tertaut di daftar task (tanpa N+1). Ber-prefix tabel
     *  karena relasi DailyTask::visit() (ofMany) men-join subquery ke tabel visits. */
    public const SUMMARY_COLUMNS = 'visit:visits.id,visits.daily_task_id,visits.user_id,visits.status,visits.result,visits.check_in_at,visits.check_out_at,visits.check_in_distance,visits.outside_radius,visits.no_outlet_location';

    protected $fillable = [
        'user_id',
        'outlet_id',
        'daily_task_id',
        'area_id',
        'status',
        'check_in_at',
        'check_in_latitude',
        'check_in_longitude',
        'check_in_accuracy',
        'check_in_distance',
        'check_in_photo_path',
        'outside_radius',
        'no_outlet_location',
        'check_out_at',
        'check_out_latitude',
        'check_out_longitude',
        'result',
        'notes',
        'cancel_reason',
    ];

    protected $attributes = [
        'status' => 'berjalan',
        'outside_radius' => false,
        'no_outlet_location' => false,
    ];

    protected function casts(): array
    {
        return [
            'status' => VisitStatus::class,
            'result' => VisitResult::class,
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
            'check_in_latitude' => 'float',
            'check_in_longitude' => 'float',
            'check_in_accuracy' => 'float',
            'check_in_distance' => 'float',
            'check_out_latitude' => 'float',
            'check_out_longitude' => 'float',
            'outside_radius' => 'boolean',
            'no_outlet_location' => 'boolean',
        ];
    }

    // ------------------------------------------------------------------
    // Relasi
    // ------------------------------------------------------------------

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class)->withTrashed();
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(DailyTask::class, 'daily_task_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(VisitPhoto::class)->orderBy('id');
    }

    /**
     * Order yang dibuat dari kunjungan ini (Take Order).
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Dokumen konsinyasi yang dibuat dari kunjungan ini (Titip Barang).
     */
    public function consignmentDocuments(): HasMany
    {
        return $this->hasMany(ConsignmentDocument::class);
    }

    /** Pembayaran tagihan konsinyasi yang dicatat dari kunjungan ini. */
    public function consignmentPayments(): HasMany
    {
        return $this->hasMany(ConsignmentPayment::class);
    }

    // ------------------------------------------------------------------
    // Accessor
    // ------------------------------------------------------------------

    public function isRunning(): bool
    {
        return $this->status === VisitStatus::Berjalan;
    }

    /** "12 menit", "1 jam 5 menit"; kunjungan berjalan dihitung sampai sekarang. */
    protected function durationLabel(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->check_in_at) {
                return '-';
            }

            $end = $this->check_out_at ?? ($this->isRunning() ? now() : null);
            if ($end === null) {
                return '-';
            }

            return self::formatMinutes((int) floor(max(0, $end->getTimestamp() - $this->check_in_at->getTimestamp()) / 60));
        });
    }

    public static function formatMinutes(int $minutes): string
    {
        if ($minutes < 1) {
            return '< 1 menit';
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $h > 0 ? trim($h.' jam'.($m > 0 ? ' '.$m.' menit' : '')) : $m.' menit';
    }

    protected function resultLabel(): Attribute
    {
        return Attribute::get(fn () => $this->result?->label() ?? '-');
    }

    protected function statusLabel(): Attribute
    {
        return Attribute::get(fn () => $this->status?->label() ?? '-');
    }

    /** URL foto check-in lewat route terproteksi (izin dicek di VisitPhotoController). */
    protected function checkInPhotoUrl(): Attribute
    {
        return Attribute::get(fn () => $this->exists ? route('visits.check-in-photo', $this) : null);
    }

    /** Jam (WIB) "08.15". */
    public static function clock(?\DateTimeInterface $at): ?string
    {
        return $at ? CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE)->format('H.i') : null;
    }

    /** "35 m" / "1,4 km". */
    public static function formatDistance(?float $meters): ?string
    {
        if ($meters === null) {
            return null;
        }

        return $meters < 1000
            ? number_format(round($meters), 0, ',', '.').' m'
            : number_format($meters / 1000, 1, ',', '.').' km';
    }

    // ------------------------------------------------------------------
    // Scope
    // ------------------------------------------------------------------

    public function scopeRunning(Builder $query): void
    {
        $query->where('status', VisitStatus::Berjalan->value);
    }

    /** Check-in pada tanggal WIB tertentu (default hari ini). */
    public function scopeOnDay(Builder $query, ?string $date = null): void
    {
        $day = CarbonImmutable::parse($date ?? DailyTask::today(), self::TIMEZONE)->startOfDay();

        $query->where('check_in_at', '>=', $day->utc())
            ->where('check_in_at', '<', $day->addDay()->utc());
    }
}
