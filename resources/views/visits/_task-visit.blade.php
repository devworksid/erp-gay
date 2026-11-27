{{--
    Ringkasan kunjungan tertaut di baris task (Daily Task per Area master & Mapping/Jadwal ASM):
    hasil (teks berwarna), jarak check-in, tanda "Di luar radius" / "Tanpa titik lokasi" (amber),
    dan link "Lihat kunjungan". Tidak menampilkan apa pun bila task belum punya kunjungan.
    Variabel: $visit (Visit|null, kolom Visit::SUMMARY_COLUMNS), $url (link detail sesuai role).
--}}
@if ($visit)
    @php
        $distance = \App\Models\Visit::formatDistance($visit->check_in_distance);
    @endphp
    <p class="mt-0.5 flex flex-wrap items-baseline gap-x-2 text-xs">
        @if ($visit->result)
            <span class="font-bold {{ $visit->result->textClass() }}">{{ $visit->result_label }}</span>
        @else
            <span class="font-bold {{ $visit->status->textClass() }}">Kunjungan {{ mb_strtolower($visit->status_label) }}</span>
        @endif
        @if ($distance)
            <span class="tabular-nums text-slate-500 dark:text-slate-400">{{ $distance }}</span>
        @endif
        @if ($visit->outside_radius)
            <span class="font-medium text-amber-700 dark:text-amber-400">Di luar radius</span>
        @elseif ($visit->no_outlet_location)
            <span class="font-medium text-amber-700 dark:text-amber-400">Tanpa titik lokasi</span>
        @endif
        @if ($url)
            <a href="{{ $url }}" class="rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500">Lihat kunjungan</a>
        @endif
    </p>
@endif
