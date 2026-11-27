<?php

namespace App\Enums;

/**
 * Status task kunjungan harian.
 *
 * Disimpan di kolom daily_tasks.status: dijadwalkan, berjalan, selesai, dibatalkan.
 * "terlewat" TIDAK disimpan: dihitung = status dijadwalkan dan tanggal task sudah lewat
 * dari hari ini (WIB). Satu-satunya aturan ada di effective() dan
 * DailyTask::scopeEffectiveStatus().
 */
enum DailyTaskStatus: string
{
    case Dijadwalkan = 'dijadwalkan';
    case Berjalan = 'berjalan';
    case Selesai = 'selesai';
    case Terlewat = 'terlewat';
    case Dibatalkan = 'dibatalkan';

    /**
     * Status efektif dari status tersimpan + tanggal task (format Y-m-d).
     */
    public static function effective(self $stored, string $taskDate, string $today): self
    {
        return $stored === self::Dijadwalkan && $taskDate < $today ? self::Terlewat : $stored;
    }

    public function label(): string
    {
        return match ($this) {
            self::Dijadwalkan => 'Dijadwalkan',
            self::Berjalan => 'Berjalan',
            self::Selesai => 'Selesai',
            self::Terlewat => 'Terlewat',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    /**
     * Warna teks (tanpa latar/badge).
     */
    public function textClass(): string
    {
        return match ($this) {
            self::Dijadwalkan => 'text-slate-600 dark:text-slate-300',
            self::Berjalan => 'text-blue-700 dark:text-blue-400',
            self::Selesai => 'text-emerald-700 dark:text-emerald-400',
            self::Terlewat => 'text-red-700 dark:text-red-400',
            self::Dibatalkan => 'text-slate-400 dark:text-slate-500',
        };
    }

    /** Status yang benar-benar disimpan di database (tanpa terlewat). */
    public function isStored(): bool
    {
        return $this !== self::Terlewat;
    }

    /**
     * @return list<string>
     */
    public static function storedValues(): array
    {
        return array_values(array_map(fn (self $s) => $s->value, array_filter(self::cases(), fn (self $s) => $s->isStored())));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
