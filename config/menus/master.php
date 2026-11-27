<?php

/*
|--------------------------------------------------------------------------
| Menu panel MASTER (sidebar desktop, bottom nav & sheet "Lainnya" mobile)
|--------------------------------------------------------------------------
| Dibaca App\Support\PanelMenu::for('master'). Struktur item & grup: lihat PanelMenu.
| Item yang route-nya belum terdaftar disembunyikan otomatis; grup kosong dibuang.
*/

return [
    'groups' => [
        ['label' => null, 'sheet' => false, 'items' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'squares-2x2', 'route' => 'master.dashboard', 'active' => 'master.dashboard',
             'bottom' => ['order' => 1, 'label' => 'Beranda', 'icon' => 'home']],
            ['key' => 'approvals', 'label' => 'Approval', 'icon' => 'check-badge', 'route' => 'master.approvals.index', 'active' => 'master.approvals.*',
             'count' => 'approvals', 'countLabel' => 'menunggu',
             'bottom' => ['order' => 2]],
        ]],
        ['label' => 'Pengguna & Wilayah', 'sheet' => true, 'items' => [
            ['key' => 'users', 'label' => 'Pengguna', 'icon' => 'users', 'route' => 'master.users.index', 'active' => 'master.users.*'],
            ['key' => 'attendances', 'label' => 'Absensi Pengguna', 'icon' => 'calendar-days', 'route' => 'master.attendances.index', 'active' => 'master.attendances.*'],
            ['key' => 'areas', 'label' => 'Area', 'icon' => 'map-pin', 'route' => 'master.areas.index', 'active' => 'master.areas.*'],
            ['key' => 'outlets', 'label' => 'Outlet', 'icon' => 'building-storefront', 'route' => 'master.outlets.index', 'active' => 'master.outlets.*',
             'bottom' => ['order' => 3]],
            ['key' => 'tagging-map', 'label' => 'Tagging Map', 'icon' => 'map', 'route' => 'master.tagging-map.index', 'active' => 'master.tagging-map.*'],
        ]],
        ['label' => 'Penugasan', 'sheet' => true, 'items' => [
            ['key' => 'asm-rotations', 'label' => 'Rotasi Area ASM', 'icon' => 'arrows-right-left', 'route' => 'master.asm-rotations.index', 'active' => 'master.asm-rotations.*'],
            ['key' => 'daily-tasks', 'label' => 'Daily Task per Area', 'icon' => 'clipboard-document-list', 'route' => 'master.daily-tasks.index', 'active' => 'master.daily-tasks.*'],
        ]],
        ['label' => 'Produk', 'sheet' => true, 'items' => [
            ['key' => 'products', 'label' => 'Produk', 'icon' => 'cube', 'route' => 'master.products.index', 'active' => 'master.products.*'],
            ['key' => 'logistics-report', 'label' => 'Laporan Logistik', 'icon' => 'archive-box', 'route' => 'master.logistics-report.index', 'active' => 'master.logistics-report.*'],
        ]],
        ['label' => 'Laporan', 'sheet' => true, 'items' => [
            ['key' => 'reports', 'label' => 'Export Laporan', 'icon' => 'arrow-down-tray', 'route' => 'master.reports.index', 'active' => 'master.reports.*'],
        ]],
        ['label' => 'Komunikasi', 'sheet' => false, 'items' => [
            ['key' => 'messages', 'label' => 'Message Box', 'icon' => 'chat-bubble-left-right', 'route' => 'master.messages.index', 'active' => 'master.messages.*',
             'count' => 'messages', 'countLabel' => 'belum dibaca', 'poll' => 'master.messages.unread-count',
             'bottom' => ['order' => 4, 'label' => 'Pesan']],
        ]],
        ['label' => 'Akun', 'sheet' => false, 'items' => [
            ['key' => 'profile', 'label' => 'Profil Saya', 'icon' => 'user-circle', 'route' => 'master.profile.edit', 'active' => 'master.profile.*'],
        ]],
    ],
];
