@php
    use App\Enums\DailyTaskStatus;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $time = fn ($dt) => $dt ? $dt->timezone('Asia/Jakarta')->format('H.i') : '-';
    $stats = $summary['stats'];

    $hasFilters = $filters['area'] !== '' || $filters['asm'] !== '' || $filters['sales'] !== '' || $filters['status'] !== '';
    // Tanggal ikut dibawa saat pindah hari / hapus filter (hari ini = tanpa parameter).
    $dateParam = fn (string $date) => $date === \App\Models\DailyTask::today() ? [] : ['date' => $date];
    $withFilters = fn (string $date) => array_filter([
        'area' => $filters['area'], 'asm' => $filters['asm'], 'sales' => $filters['sales'], 'status' => $filters['status'],
    ], fn ($v) => $v !== '') + $dateParam($date);

    $navButton = 'inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md border border-slate-300 bg-white text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
@endphp

<x-master-layout title="Daily Task per Area" :flash="false">
    {{-- 1. Header band --}}
    <x-page-header label="PENUGASAN" title="Daily Task per Area" subtitle="Pantau task kunjungan yang dibuat ASM setiap hari." />

    {{-- 2. Kartu statistik (tanggal & filter terpilih), menimpa header band --}}
    <x-page-overlap>
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total task</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['total']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $num($stats['sales']) }} sales bertugas</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Selesai</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $num($stats['done']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $stats['percent'] }}% dari total</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Belum selesai</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $num($stats['pending']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Dijadwalkan + berjalan</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Terlewat</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ $num($stats['missed']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tidak dikunjungi</p>
            </div>
        </div>
    </x-page-overlap>

    {{-- 3. Filter otomatis --}}
    <section aria-label="Filter task" class="{{ $card }} mt-6 p-4 sm:p-6">
        <x-filter-bar :action="route('master.daily-tasks.index')" label="Filter task"
                      grid="md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6"
                      :active="$hasFilters"
                      :clear-url="route('master.daily-tasks.index', $dateParam($summary['date']))"
                      :summary="'Menampilkan '.$num($summary['taskCount']).' task di '.$num($summary['areaCount']).' area'">
            {{-- Tanggal: ‹ [tanggal] › + Hari ini --}}
            <div class="min-w-0 md:col-span-2">
                <div class="flex items-baseline justify-between gap-3">
                    <x-input-label for="filter-date" value="Tanggal" />
                    @unless ($summary['isToday'])
                        <a href="{{ route('master.daily-tasks.index', $withFilters(\App\Models\DailyTask::today())) }}" class="{{ $link }} text-sm">Hari ini</a>
                    @endunless
                </div>
                <div class="mt-1.5 flex items-center gap-2">
                    <a href="{{ route('master.daily-tasks.index', $withFilters($summary['prevDate'])) }}" class="{{ $navButton }}" aria-label="Hari sebelumnya" title="Hari sebelumnya">
                        <x-icon name="chevron-left" />
                    </a>
                    <x-text-input id="filter-date" type="date" name="date" :value="$summary['date']" class="block h-11 min-w-0 flex-1" required />
                    <a href="{{ route('master.daily-tasks.index', $withFilters($summary['nextDate'])) }}" class="{{ $navButton }}" aria-label="Hari berikutnya" title="Hari berikutnya">
                        <x-icon name="chevron-right" />
                    </a>
                </div>
                <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ $summary['dateLabel'] }}{{ $summary['isToday'] ? ' (hari ini)' : '' }}</p>
            </div>

            <div class="min-w-0">
                <x-input-label for="filter-area" value="Area" />
                <x-select-input id="filter-area" name="area" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach ($options['areas'] as $opt)
                        <option value="{{ $opt->id }}" @selected($filters['area'] === (string) $opt->id)>{{ $opt->name }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-asm" value="ASM" />
                <x-select-input id="filter-asm" name="asm" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach ($options['asms'] as $opt)
                        <option value="{{ $opt->id }}" @selected($filters['asm'] === (string) $opt->id)>{{ $opt->name }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-sales" value="Sales" />
                <x-select-input id="filter-sales" name="sales" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach ($options['sales'] as $opt)
                        <option value="{{ $opt->id }}" @selected($filters['sales'] === (string) $opt->id)>{{ $opt->name }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-status" value="Status" />
                <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach (DailyTaskStatus::cases() as $st)
                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </x-select-input>
            </div>
        </x-filter-bar>
    </section>

    {{-- 4. Daftar per area --}}
    @if ($summary['groups']->isEmpty())
        <section class="{{ $card }} mt-6 px-4 py-12 text-center">
            @if ($hasFilters)
                <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada task yang cocok dengan filter pada {{ $summary['dateLabel'] }}.</p>
                <a href="{{ route('master.daily-tasks.index', $dateParam($summary['date'])) }}" class="{{ $link }} mt-2 inline-flex min-h-[44px] items-center text-sm sm:min-h-0">Hapus filter</a>
            @else
                <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada task pada {{ $summary['dateLabel'] }}.</p>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Task dibuat oleh ASM lewat menu Mapping Task.</p>
            @endif
        </section>
    @else
        <div class="mt-6 space-y-6">
            @foreach ($summary['groups'] as $group)
                @php $panelId = 'area-tasks-'.$group['area']->id; @endphp
                <section x-data="{ open: true }" aria-labelledby="{{ $panelId }}-title" class="{{ $card }} overflow-hidden">
                    {{-- Header (klik untuk buka/tutup) --}}
                    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-controls="{{ $panelId }}"
                            class="flex w-full flex-wrap items-center justify-between gap-x-6 gap-y-3 px-5 py-4 text-left hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 dark:hover:bg-slate-800/50 dark:focus-visible:ring-blue-500">
                        <span class="min-w-0">
                            <span id="{{ $panelId }}-title" class="block break-words text-base font-semibold text-slate-900 dark:text-slate-100">{{ $group['area']->name }}</span>
                            <span class="mt-0.5 block text-sm text-slate-500 dark:text-slate-400">ASM: {{ $group['asm'] ?? 'Belum ada ASM' }}</span>
                        </span>
                        <span class="flex w-full items-center gap-3 sm:w-auto">
                            <span class="whitespace-nowrap text-sm font-medium tabular-nums text-slate-700 dark:text-slate-300">{{ $num($group['done']) }}/{{ $num($group['total']) }} selesai</span>
                            <span class="h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-slate-200 sm:w-40 sm:flex-none dark:bg-slate-800"
                                  role="progressbar" aria-label="Progres {{ $group['area']->name }}"
                                  aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $group['percent'] }}">
                                <span class="block h-full rounded-full bg-emerald-600" style="width: {{ $group['percent'] }}%"></span>
                            </span>
                            <span class="whitespace-nowrap text-xs text-slate-500 dark:text-slate-400" x-text="open ? 'Tutup' : 'Buka'">Tutup</span>
                        </span>
                    </button>

                    <div id="{{ $panelId }}" x-show="open" class="border-t border-slate-200 dark:border-slate-800">
                        {{-- Desktop & tablet: tabel (scroll horizontal hanya di dalam kotak ini) --}}
                        <div class="hidden overflow-x-auto md:block">
                            <table class="w-full min-w-[900px] text-left text-sm">
                                <thead>
                                    <tr class="whitespace-nowrap border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                        <th scope="col" class="w-16 py-3 pl-5 pr-3">Urutan</th>
                                        <th scope="col" class="px-3 py-3">Sales</th>
                                        <th scope="col" class="px-3 py-3">Outlet</th>
                                        <th scope="col" class="px-3 py-3">Status outlet</th>
                                        <th scope="col" class="px-3 py-3">Status task</th>
                                        <th scope="col" class="px-3 py-3">Check-in</th>
                                        <th scope="col" class="px-3 py-3">Selesai</th>
                                        <th scope="col" class="py-3 pl-3 pr-5">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    @foreach ($group['tasks'] as $task)
                                        @php $status = $task->effective_status; $outlet = $task->outlet; @endphp
                                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                            <td class="py-3 pl-5 pr-3 tabular-nums text-slate-500 dark:text-slate-400">{{ $task->sequence ?? '-' }}</td>
                                            <td class="min-w-[10rem] px-3 py-3">
                                                <p class="font-medium text-slate-900 dark:text-slate-100">{{ $task->sales?->name ?? '-' }}</p>
                                                @if ($task->sales)
                                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ '@'.$task->sales->username }}</p>
                                                @endif
                                            </td>
                                            <td class="min-w-[12rem] px-3 py-3">
                                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $outlet?->code }}</p>
                                                @if ($outlet && ! $outlet->trashed())
                                                    <a href="{{ route('master.outlets.show', $outlet) }}" class="{{ $link }} font-semibold">{{ $outlet->name }}</a>
                                                @else
                                                    <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $outlet?->name ?? '-' }} <span class="font-normal text-slate-500 dark:text-slate-400">(dihapus)</span></p>
                                                @endif
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-3 font-bold {{ $outlet?->order_status?->textClass() }}">{{ $outlet?->order_status_label ?? '-' }}</td>
                                            <td class="whitespace-nowrap px-3 py-3">
                                                <p class="font-bold {{ $status->textClass() }}">{{ $status->label() }}</p>
                                                @include('visits._task-visit', ['visit' => $task->visit, 'url' => $task->visit ? route('master.visits.show', $task->visit) : null])
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-600 dark:text-slate-400">{{ $time($task->checked_in_at) }}</td>
                                            <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-600 dark:text-slate-400">{{ $time($task->completed_at) }}</td>
                                            <td class="max-w-[16rem] py-3 pl-3 pr-5 text-slate-600 dark:text-slate-400">
                                                <p class="truncate" @if (filled($task->notes)) title="{{ $task->notes }}" @endif>{{ $task->notes ?: '-' }}</p>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- Mobile: baris kartu ringkas --}}
                        <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                            @foreach ($group['tasks'] as $task)
                                @php $status = $task->effective_status; $outlet = $task->outlet; @endphp
                                <li class="px-5 py-3">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $outlet?->code }}</p>
                                            @if ($outlet && ! $outlet->trashed())
                                                <a href="{{ route('master.outlets.show', $outlet) }}" class="{{ $link }} break-words font-semibold">{{ $outlet->name }}</a>
                                            @else
                                                <p class="break-words font-semibold text-slate-900 dark:text-slate-100">{{ $outlet?->name ?? '-' }}</p>
                                            @endif
                                        </div>
                                        <span class="shrink-0 text-sm font-bold {{ $status->textClass() }}">{{ $status->label() }}</span>
                                    </div>
                                    <p class="mt-1 text-sm text-slate-700 dark:text-slate-300">{{ $task->sales?->name ?? '-' }} · Urutan {{ $task->sequence ?? '-' }}</p>
                                    <p class="mt-0.5 text-xs tabular-nums text-slate-500 dark:text-slate-400">Check-in {{ $time($task->checked_in_at) }} · Selesai {{ $time($task->completed_at) }}</p>
                                    @include('visits._task-visit', ['visit' => $task->visit, 'url' => $task->visit ? route('master.visits.show', $task->visit) : null])
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endforeach
        </div>
    @endif

    {{-- 5. Area aktif tanpa task --}}
    @if ($summary['areasWithoutTasks'] !== [])
        <p class="mt-4 text-sm text-slate-500 dark:text-slate-400">
            Area tanpa task {{ $summary['isToday'] ? 'hari ini' : 'pada tanggal ini' }}: {{ implode(', ', $summary['areasWithoutTasks']) }}.
        </p>
    @endif
</x-master-layout>
