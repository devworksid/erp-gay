{{--
    Link teks "Lihat" yang membuka dialog foto absen (masuk & pulang) lewat ask() di elemen induk
    (lihat master.attendances._dialog). "-" bila tidak ada foto.
    $row: baris harian (user, photos, in, out), $date: label tanggal, $link/$muted: kelas.
--}}
@if ($row['photos'])
    @php
        $payload = [
            'name' => $row['user']->name,
            'date' => $date,
            'in' => $row['photos']['in'] ?? null,
            'out' => $row['photos']['out'] ?? null,
            'inTime' => $row['in'] ?? '-',
            'outTime' => $row['out'] ?? '-',
        ];
    @endphp
    <button type="button" class="{{ $link }}"
            x-on:click="ask('photos', $el, {{ \Illuminate\Support\Js::from($payload) }})"
            aria-label="Lihat foto absen {{ $row['user']->name }}">{{ $label ?? 'Lihat' }}</button>
@else
    <span class="{{ $muted }}">-</span>
@endif
