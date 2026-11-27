<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Teks biasa -> HTML aman dengan URL http/https menjadi link.
 * Seluruh teks di-escape DULU (tanpa HTML mentah dari pengguna), baru URL di teks yang sudah
 * di-escape dibungkus <a>. Baris baru dipertahankan lewat CSS (white-space: pre-line).
 */
final class Linkify
{
    public static function html(?string $text): HtmlString
    {
        $escaped = e((string) $text);

        $html = preg_replace_callback('~\bhttps?://[^\s<>"\']+~iu', function (array $m) {
            $url = $m[0];
            // Tanda baca penutup kalimat bukan bagian URL.
            $trail = '';
            while ($url !== '' && preg_match('~[.,;:!?)\]]$~', $url)) {
                $trail = substr($url, -1).$trail;
                $url = substr($url, 0, -1);
            }

            return '<a href="'.$url.'" target="_blank" rel="noopener noreferrer nofollow" '
                .'class="break-all font-medium text-blue-700 underline underline-offset-2 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">'
                .$url.'</a>'.$trail;
        }, $escaped);

        return new HtmlString($html ?? $escaped);
    }
}
