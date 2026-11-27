<?php

namespace App\Enums;

/**
 * Status absensi harian satu pengguna. TIDAK disimpan: dihitung oleh
 * App\Services\AttendanceStatusService dari absensi, izin, dan hari kerja.
 */
enum AttendanceStatus: string
{
    case Hadir = 'hadir';
    case Terlambat = 'terlambat';
    case Cuti = 'cuti';
    case Sakit = 'sakit';
    case Izin = 'izin';
    case Libur = 'libur';
    case TidakHadir = 'tidak_hadir';
    case BelumAbsen = 'belum_absen';

    public function label(): string
    {
        return match ($this) {
            self::Hadir => 'Hadir',
            self::Terlambat => 'Terlambat',
            self::Cuti => 'Cuti',
            self::Sakit => 'Sakit',
            self::Izin => 'Izin',
            self::Libur => 'Libur',
            self::TidakHadir => 'Tidak hadir',
            self::BelumAbsen => 'Belum absen',
        };
    }

    public function textClass(): string
    {
        return match ($this) {
            self::Hadir => 'text-emerald-700 dark:text-emerald-400',
            self::Terlambat => 'text-amber-700 dark:text-amber-400',
            self::Cuti, self::Sakit, self::Izin => 'text-blue-700 dark:text-blue-400',
            self::TidakHadir => 'text-red-700 dark:text-red-400',
            self::BelumAbsen => 'text-slate-500 dark:text-slate-400',
            self::Libur => 'text-slate-400 dark:text-slate-500',
        };
    }

    /** Hadir di tempat kerja (tepat waktu atau terlambat). */
    public function isPresent(): bool
    {
        return $this === self::Hadir || $this === self::Terlambat;
    }

    public function isLeave(): bool
    {
        return in_array($this, [self::Cuti, self::Sakit, self::Izin], true);
    }

    public static function fromLeave(LeaveType $type): self
    {
        return match ($type) {
            LeaveType::Cuti => self::Cuti,
            LeaveType::Sakit => self::Sakit,
            LeaveType::Izin => self::Izin,
        };
    }
}
