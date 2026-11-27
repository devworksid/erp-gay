<?php

/*
|--------------------------------------------------------------------------
| Menu panel Sales (sidebar desktop, bottom nav & sheet "Lainnya" mobile)
|--------------------------------------------------------------------------
| Dibaca App\Support\PanelMenu::for('sales'). Struktur sama dengan config/menus/asm.php.
|
| Sidebar & bottom nav: Beranda saja. Sheet "Lainnya": Profil Saya (+ tombol Keluar dari layout).
| Profil Saya sementara memakai route profil bawaan ('profile.edit'), tidak tampil di sidebar.
*/

return [
    'groups' => [
        ['label' => null, 'sheet' => false, 'items' => [
            ['key' => 'dashboard', 'label' => 'Beranda', 'icon' => 'home', 'route' => 'sales.dashboard', 'active' => 'sales.dashboard',
             'bottom' => ['order' => 1]],
        ]],
        ['label' => 'Akun', 'sheet' => false, 'items' => [
            ['key' => 'profile', 'label' => 'Profil Saya', 'icon' => 'user-circle', 'route' => 'profile.edit', 'active' => 'profile.*',
             'sidebar' => false],
        ]],
    ],
];
