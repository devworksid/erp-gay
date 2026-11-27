{{--
    Layout panel ASM: pembungkus tipis layouts/panel dengan konfigurasi ASM.
    Menu dari config/menus/asm.php (hanya item yang route-nya sudah ada).
    Angka badge (approval & pesan ASM) diisi saat halamannya dibuat; sementara kosong (= 0).
--}}
@include('layouts.panel', ['panel' => [
    'label' => 'Panel ASM',
    'root' => 'ASM',
    'menu' => \App\Support\PanelMenu::for('asm'),
    'counts' => [],
    // Titik hijau di menu Kunjungan selama ASM punya kunjungan berjalan (satu query ringan).
    'dots' => ['activeVisit' => auth()->check() && \App\Models\Visit::query()->where('user_id', auth()->id())->running()->exists()],
    'pollUrl' => \Illuminate\Support\Facades\Route::has('asm.messages.unread-count') ? route('asm.messages.unread-count') : null,
    'profileRoute' => 'asm.profile.edit',
    'profileActive' => 'asm.profile.*',
]])
