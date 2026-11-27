{{--
    Layout panel Sales: pembungkus tipis layouts/panel dengan konfigurasi Sales.
    Menu dari config/menus/sales.php: Beranda saja; sheet "Lainnya" berisi Profil Saya & Keluar.
    Tanpa angka badge maupun pembaruan berkala.
--}}
@include('layouts.panel', ['panel' => [
    'label' => 'Panel Sales',
    'root' => 'Sales',
    'menu' => \App\Support\PanelMenu::for('sales'),
    // Sementara memakai profil bawaan Breeze (route 'profile.edit').
    'profileRoute' => 'profile.edit',
    'profileActive' => 'profile.*',
]])
