<?php

/*
|--------------------------------------------------------------------------
| Absensi ASM & Sales
|--------------------------------------------------------------------------
| BELUM DIKONFIRMASI KLIEN: semua nilai di sini bisa diubah lewat .env tanpa mengubah kode.
| Dibaca lewat config('attendance.*'). Setelah mengubah .env di server produksi,
| jalankan php artisan config:clear (atau config:cache).
|
| Jam & tanggal memakai zona waktu Asia/Jakarta (WIB).
*/

return [
    // Absen masuk SETELAH jam ini (+ toleransi) = terlambat. Format HH:MM.
    // Dibandingkan per menit: 08:00:45 masih tepat waktu, 08:01 terlambat.
    'start_time' => env('ATTENDANCE_START_TIME', '08:00'),

    // Toleransi keterlambatan dalam menit (0 = tanpa toleransi).
    'late_tolerance_minutes' => (int) env('ATTENDANCE_LATE_TOLERANCE_MINUTES', 0),

    // Hari kerja, nomor hari ISO (1 = Senin ... 7 = Minggu).
    // .env: ATTENDANCE_WORK_DAYS=1,2,3,4,5,6
    'work_days' => array_values(array_map('intval', array_filter(
        explode(',', (string) env('ATTENDANCE_WORK_DAYS', '1,2,3,4,5,6')),
        fn ($day) => trim($day) !== '',
    ))),

    // Dipakai fitur absen (ASM/Sales) nanti.
    'require_location' => (bool) env('ATTENDANCE_REQUIRE_LOCATION', true),
    'require_photo' => (bool) env('ATTENDANCE_REQUIRE_PHOTO', true),
];
