{{-- Beranda Sales (sementara): header sapaan + kartu placeholder. --}}
<x-sales-layout title="Beranda" :flash="false">
    <x-page-header label="BERANDA"
                   :title="'Halo, '.$greetingName"
                   :subtitle="$todayLabel.' · Area '.$areaName" />

    <x-page-overlap class="space-y-6">
        <section class="rounded-xl border border-slate-200 bg-white px-4 py-10 text-center shadow-sm sm:px-6 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-sm text-slate-500 dark:text-slate-400">Beranda Sales sedang disiapkan.</p>
        </section>
    </x-page-overlap>
</x-sales-layout>
