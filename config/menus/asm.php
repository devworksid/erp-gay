<?php

/*
|--------------------------------------------------------------------------
| Menu panel ASM (sidebar desktop, bottom nav & sheet "Lainnya" mobile)
|--------------------------------------------------------------------------
| Dibaca App\Support\PanelMenu::for('asm'). Struktur sama dengan config/menus/master.php.
|
| Ini RENCANA lengkap menu ASM. Item hanya tampil bila route-nya sudah terdaftar
| (Route::has), jadi menu muncul sendiri saat halamannya dibuat dengan nama route di bawah.
| Grup yang semua itemnya belum ada tidak ditampilkan.
|
| Bottom nav TETAP 5 kolom: Beranda, Kunjungan, Task (Mapping Task), Jadwal (Jadwal Area) + "Lainnya".
| Label bottom dibuat pendek supaya muat satu baris (text-[11px]) di lebar 360px.
| Menu lain (termasuk Approval & Pesan saat halamannya dibuat) ada di sheet "Lainnya".
| Profil Saya tidak tampil di sidebar ('sidebar' => false); hanya di sheet "Lainnya" & ikon top bar.
| 'dot' => kunci di $panel['dots'] (layouts/asm.blade.php): titik hijau kecil bila bernilai true.
*/

return [
    'groups' => [
        ['label' => null, 'sheet' => false, 'items' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'squares-2x2', 'route' => 'asm.dashboard', 'active' => 'asm.dashboard',
             'bottom' => ['order' => 1, 'label' => 'Beranda', 'icon' => 'home']],
        ]],
        ['label' => 'Penugasan', 'sheet' => true, 'items' => [
            ['key' => 'sales-accounts', 'label' => 'Akun Sales', 'icon' => 'users', 'route' => 'asm.sales-accounts.index', 'active' => 'asm.sales-accounts.*'],
            ['key' => 'sales-rotations', 'label' => 'Rotasi Area Sales', 'icon' => 'arrows-right-left', 'route' => 'asm.sales-rotations.index', 'active' => 'asm.sales-rotations.*'],
            ['key' => 'mapping-tasks', 'label' => 'Mapping Task', 'icon' => 'clipboard-document-list', 'route' => 'asm.mapping-tasks.index', 'active' => 'asm.mapping-tasks.*',
             'bottom' => ['order' => 3, 'label' => 'Task']],
            ['key' => 'schedules', 'label' => 'Jadwal Area', 'icon' => 'calendar-days', 'route' => 'asm.schedules.index', 'active' => 'asm.schedules.*',
             'bottom' => ['order' => 4, 'label' => 'Jadwal']],
        ]],
        ['label' => 'Kunjungan', 'sheet' => true, 'items' => [
            // active asm.visits.* juga menandai halaman turunan (pilih outlet, check-in, laporan, detail).
            ['key' => 'visits', 'label' => 'Kunjungan', 'icon' => 'map-pin', 'route' => 'asm.visits.index', 'active' => 'asm.visits.*',
             'dot' => 'activeVisit', 'dotLabel' => 'kunjungan berjalan',
             'bottom' => ['order' => 2]],
            ['key' => 'task-history', 'label' => 'Riwayat Tugas', 'icon' => 'clock', 'route' => 'asm.task-history.index', 'active' => 'asm.task-history.*'],
            ['key' => 'tagging-map', 'label' => 'Tagging Map', 'icon' => 'map', 'route' => 'asm.tagging-map.index', 'active' => 'asm.tagging-map.*'],
        ]],
        ['label' => 'Transaksi', 'sheet' => true, 'items' => [
            ['key' => 'orders', 'label' => 'Order', 'icon' => 'shopping-cart', 'route' => 'asm.orders.index', 'active' => 'asm.orders.*'],
            ['key' => 'order-recap', 'label' => 'Rekap Order', 'icon' => 'chart-bar', 'route' => 'asm.order-recap.index', 'active' => 'asm.order-recap.*'],
            ['key' => 'cashier', 'label' => 'Kasir', 'icon' => 'banknotes', 'route' => 'asm.cashier.index', 'active' => 'asm.cashier.*'],
            ['key' => 'consignments', 'label' => 'Konsinyasi', 'icon' => 'archive-box-arrow-down', 'route' => 'asm.consignments.index', 'active' => 'asm.consignments.*'],
            ['key' => 'consignment-report', 'label' => 'Report Konsinyasi', 'icon' => 'document-text', 'route' => 'asm.consignment-report.index', 'active' => 'asm.consignment-report.*'],
        ]],
        ['label' => 'Persetujuan', 'sheet' => true, 'items' => [
            ['key' => 'approvals', 'label' => 'Approval', 'icon' => 'check-badge', 'route' => 'asm.approvals.index', 'active' => 'asm.approvals.*',
             'count' => 'approvals', 'countLabel' => 'menunggu'],
            ['key' => 'submissions', 'label' => 'Pengajuan', 'icon' => 'paper-airplane', 'route' => 'asm.submissions.index', 'active' => 'asm.submissions.*'],
        ]],
        ['label' => 'Lainnya', 'sheet' => true, 'items' => [
            ['key' => 'attendances', 'label' => 'Absensi', 'icon' => 'calendar-days', 'route' => 'asm.attendances.index', 'active' => 'asm.attendances.*'],
            ['key' => 'reports', 'label' => 'Export Laporan Area', 'icon' => 'arrow-down-tray', 'route' => 'asm.reports.index', 'active' => 'asm.reports.*'],
            ['key' => 'messages', 'label' => 'Komunikasi', 'icon' => 'chat-bubble-left-right', 'route' => 'asm.messages.index', 'active' => 'asm.messages.*',
             'count' => 'messages', 'countLabel' => 'belum dibaca', 'poll' => 'asm.messages.unread-count'],
        ]],
        ['label' => 'Akun', 'sheet' => false, 'items' => [
            // Hanya di sheet "Lainnya" (mobile) & ikon profil di top bar; tidak tampil di sidebar.
            ['key' => 'profile', 'label' => 'Profil Saya', 'icon' => 'user-circle', 'route' => 'asm.profile.edit', 'active' => 'asm.profile.*',
             'sidebar' => false],
        ]],
    ],
];
