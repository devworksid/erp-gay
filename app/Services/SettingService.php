<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Baca & simpan pengaturan aplikasi (tabel settings).
 *
 * Semua pengaturan dibaca sekaligus dan di-cache (Cache::rememberForever), juga diingat
 * di memori selama satu request. Cache dihapus setiap kali pengaturan disimpan.
 * Bila tabel belum ada / kosong / database error, nilai default dipakai (tanpa di-cache),
 * jadi artisan migrate & test tetap jalan.
 */
class SettingService
{
    public const CACHE_KEY = 'settings.all';

    /**
     * Nilai default (juga nilai awal di migration & SettingSeeder).
     */
    public const DEFAULTS = [
        'app_name' => 'ERP Global Artha Yasa',
        'company_name' => 'CV Global Artha Yasa',
        'app_logo_path' => null,
        'attendance_start_time' => '08:00',
        'attendance_late_tolerance' => '0',
        'attendance_work_days' => '1,2,3,4,5,6', // Senin-Sabtu
    ];

    /** @var array<string, string|null>|null */
    private ?array $loaded = null;

    /** @var array<string, string|null>|null */
    private ?array $brand = null;

    /**
     * Nilai pengaturan. Kosong/null -> $default (atau default bawaan bila $default null).
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->all()[$key] ?? null;

        if ($value === null || $value === '') {
            return $default ?? (self::DEFAULTS[$key] ?? null);
        }

        return $value;
    }

    public function set(string $key, mixed $value): void
    {
        $this->setMany([$key => $value]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value === null ? null : (string) $value],
            );
        }

        $this->flush();

        if (array_key_exists('app_name', $values)) {
            config(['app.name' => $this->get('app_name')]);
        }
    }

    /**
     * Hapus cache (permanen & memori request ini).
     */
    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->loaded = null;
        $this->brand = null;
    }

    /**
     * Inisial pengganti logo: huruf pertama dari dua kata pertama nama aplikasi,
     * huruf besar. "Dashboard ERP" -> "DE", "Sales" -> "S".
     * Rumus yang sama dipakai pratinjau Alpine di halaman Profil.
     */
    public function appInitials(?string $name = null): string
    {
        $name ??= (string) $this->get('app_name');
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $initials = implode('', array_map(
            fn (string $word) => mb_substr($word, 0, 1),
            array_slice($words, 0, 2),
        ));

        return $initials === '' ? '?' : mb_strtoupper($initials);
    }

    /**
     * Identitas aplikasi untuk view (sidebar, title, halaman login).
     *
     * @return array{name: string, company: string, initials: string, logo_path: string|null, logo_url: string|null}
     */
    public function brand(): array
    {
        if ($this->brand !== null) {
            return $this->brand;
        }

        $logoPath = $this->get('app_logo_path');

        $brand = [
            'name' => (string) $this->get('app_name'),
            'company' => (string) $this->get('company_name'),
            'initials' => $this->appInitials(),
            'logo_path' => $logoPath,
            'logo_url' => $logoPath ? Storage::disk('public')->url($logoPath) : null,
        ];

        // Hanya diingat bila pengaturan benar-benar sudah terbaca dari database.
        if ($this->loaded !== null) {
            $this->brand = $brand;
        }

        return $brand;
    }

    /**
     * @return array<string, string|null>
     */
    private function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        try {
            if (! Schema::hasTable('settings')) {
                return [];
            }

            return $this->loaded = Cache::rememberForever(
                self::CACHE_KEY,
                fn () => Setting::query()->pluck('value', 'key')->all(),
            );
        } catch (Throwable) {
            return [];
        }
    }
}
