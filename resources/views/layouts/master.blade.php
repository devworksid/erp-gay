{{--
    Layout panel MASTER: pembungkus tipis layouts/panel dengan konfigurasi master.
    Angka badge dari view composer (AppServiceProvider): $pendingApprovals (cache 60 detik),
    $unreadMessages (dipolling lewat master.messages.unread-count).
--}}
@include('layouts.panel', ['panel' => [
    'label' => 'Panel Master',
    'root' => 'Master',
    'menu' => \App\Support\PanelMenu::for('master'),
    'counts' => ['approvals' => (int) ($pendingApprovals ?? 0), 'messages' => (int) ($unreadMessages ?? 0)],
    'pollUrl' => route('master.messages.unread-count'),
    'profileRoute' => 'master.profile.edit',
    'profileActive' => 'master.profile.*',
]])
