<?php

/*
|--------------------------------------------------------------------------
| Menu panel Logistik (sidebar desktop, bottom nav & sheet "Lainnya" mobile)
|--------------------------------------------------------------------------
| Dibaca App\Support\PanelMenu::for('logistik'). Struktur sama dengan config/menus/sales.php.
|
| Sidebar & bottom nav: Beranda saja. Sheet "Lainnya": Profil Saya (+ tombol Keluar dari layout).
| Profil Saya sementara memakai route profil bawaan ('profile.edit'), tidak tampil di sidebar.
*/

return [
    'groups' => [
        ['label' => null, 'sheet' => false, 'items' => [
            ['key' => 'dashboard', 'label' => 'Beranda', 'icon' => 'home', 'route' => 'logistik.dashboard', 'active' => 'logistik.dashboard',
             'bottom' => ['order' => 1]],
        ]],
        ['label' => 'Akun', 'sheet' => false, 'items' => [
            ['key' => 'profile', 'label' => 'Profil Saya', 'icon' => 'user-circle', 'route' => 'profile.edit', 'active' => 'profile.*',
             'sidebar' => false],
        ]],
    ],
];
