<?php

namespace App\Console\Commands;

use App\Models\Outlet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Perbaikan sekali jalan untuk foto outlet yang tersimpan di tempat yang salah.
 *
 * - photo_path diawali "public/" atau "storage/" -> prefix dibuang.
 * - File ada di disk 'local' (storage/app/private) tapi tidak di disk 'public'
 *   -> dipindah ke storage/app/public dengan path yang sama.
 * - File tidak ditemukan di mana pun -> hanya dilaporkan (photo_path tidak diubah).
 *
 * Contoh: php artisan outlets:fix-photos --dry-run
 *         php artisan outlets:fix-photos
 */
class FixOutletPhotos extends Command
{
    protected $signature = 'outlets:fix-photos {--dry-run : Tampilkan rencana perbaikan tanpa mengubah apa pun}';

    protected $description = 'Pindahkan foto outlet yang salah tempat ke disk public dan perbaiki photo_path';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $public = Storage::disk('public');
        $local = Storage::disk('local');

        $counts = ['ok' => 0, 'fixed' => 0, 'missing' => 0];

        Outlet::withTrashed()
            ->whereNotNull('photo_path')
            ->where('photo_path', '!=', '')
            ->orderBy('id')
            ->each(function (Outlet $outlet) use ($dryRun, $public, $local, &$counts) {
                $original = $outlet->photo_path;
                $path = $this->normalize($original);

                // Cari file: disk public dulu, lalu disk local (path asli & yang dinormalisasi).
                $source = null;
                if ($public->exists($path)) {
                    $source = 'public';
                } else {
                    foreach (array_unique([$path, $original]) as $candidate) {
                        if ($local->exists($candidate)) {
                            $source = ['local', $candidate];
                            break;
                        }
                    }
                }

                if ($source === null) {
                    $counts['missing']++;
                    $this->warn("{$outlet->code}: file tidak ditemukan ({$original}).");

                    return;
                }

                if ($source === 'public' && $path === $original) {
                    $counts['ok']++;

                    return;
                }

                $counts['fixed']++;
                $action = $source === 'public'
                    ? "perbaiki path {$original} -> {$path}"
                    : "pindahkan storage/app/private/{$source[1]} -> storage/app/public/{$path}";
                $this->line(($dryRun ? '[dry-run] ' : '')."{$outlet->code}: {$action}");

                if ($dryRun) {
                    return;
                }

                if (is_array($source)) {
                    $public->writeStream($path, $local->readStream($source[1]));
                    $local->delete($source[1]);
                }

                // Tanpa mengubah updated_at: ini perbaikan teknis, bukan perubahan data outlet.
                $outlet->photo_path = $path;
                $outlet->timestamps = false;
                $outlet->saveQuietly();
            });

        $this->newLine();
        $this->info("Sudah benar: {$counts['ok']}, ".($dryRun ? 'akan diperbaiki' : 'diperbaiki').": {$counts['fixed']}, file hilang: {$counts['missing']}.");

        return self::SUCCESS;
    }

    /**
     * Buang prefix "public/", "storage/", "/" dan ubah "\" menjadi "/".
     */
    private function normalize(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');

        while (preg_match('#^(public|storage)/#', $path)) {
            $path = preg_replace('#^(public|storage)/#', '', $path);
        }

        return $path;
    }
}
