{{-- Isi satu baris outlet di panel Jadwal Area (template Alpine, variabel t). --}}
<span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold tabular-nums text-slate-700 dark:bg-slate-800 dark:text-slate-300" x-text="t.sequence ?? '-'"></span>
<span class="min-w-0 flex-1">
    <span class="flex items-baseline justify-between gap-3">
        <span class="min-w-0 break-words text-sm font-medium text-slate-900 dark:text-slate-100" x-text="t.outlet.name"></span>
        <span class="shrink-0 text-xs font-bold" x-bind:class="statusClass(t)" x-text="t.status_label"></span>
    </span>
    <span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400" x-show="times(t)" x-text="times(t)"></span>
    <span class="block text-xs text-slate-500 dark:text-slate-400" x-show="! hasPoint(t)">Belum ada titik lokasi</span>
    <template x-if="t.visit">
        <span class="mt-0.5 flex flex-wrap gap-x-2 text-xs">
            <span class="font-bold" x-bind:class="t.visit.result_class ?? 'text-blue-700 dark:text-blue-400'" x-text="t.visit.result_label ?? 'Kunjungan berjalan'"></span>
            <span class="tabular-nums text-slate-500 dark:text-slate-400" x-text="visitTimes(t.visit)"></span>
            <span class="tabular-nums text-slate-500 dark:text-slate-400" x-show="t.visit.distance" x-text="t.visit.distance"></span>
            <span class="font-medium text-amber-700 dark:text-amber-400" x-show="t.visit.outside_radius">Di luar radius</span>
            <span class="font-medium text-amber-700 dark:text-amber-400" x-show="t.visit.no_location">Tanpa titik lokasi</span>
        </span>
    </template>
</span>
