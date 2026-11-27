{{-- Revisi akun Sales yang DITOLAK Master. Disimpan = diajukan ulang (status kembali menunggu). --}}
<x-asm-layout title="Revisi Sales" :breadcrumbs="[
    ['label' => 'Akun Sales', 'url' => route('asm.sales-accounts.index')],
    ['label' => 'Revisi'],
]" :flash="false">
    <x-page-header label="PENUGASAN" title="Revisi Sales" :subtitle="'Perbaiki data '.$user->name.' lalu ajukan ulang ke Master.'">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('asm.sales-accounts.show', $user)">Lihat detail</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        {{-- Catatan penolakan dari Master --}}
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300" data-testid="rejection-note">
            <p class="font-semibold">Ditolak oleh {{ $user->approver?->name ?? 'Master' }}{{ $user->approved_at ? ' · '.$user->approved_at->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH.mm') : '' }}</p>
            <p class="mt-1 whitespace-pre-line break-words">{{ $user->rejection_note ?: 'Tidak ada catatan.' }}</p>
        </div>

        @include('asm.sales-accounts._form', ['mode' => 'edit'])
    </x-page-overlap>
</x-asm-layout>
