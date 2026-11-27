@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $users Dikirim controller (->paginate()->withQueryString()). */
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';

    // Teks role & status berwarna (tanpa latar).
    $roleText = [
        'asm' => 'text-blue-700 dark:text-blue-400',
        'logistik' => 'text-amber-700 dark:text-amber-400',
    ];
    $statusText = fn (bool $active) => $active
        ? 'text-emerald-700 dark:text-emerald-400'
        : 'text-red-700 dark:text-red-400';

    $avatar = 'inline-flex shrink-0 items-center justify-center rounded-full bg-blue-100 font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400';

    $btnPrimary = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg bg-blue-800 px-4 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    // Link aksi: target sentuh 44px di layar kecil.
    $action = 'inline-flex min-h-[44px] items-center rounded text-sm font-medium hover:underline focus:outline-none focus-visible:ring-2 md:min-h-0';
    $actionLink = $action.' text-blue-700 hover:text-blue-900 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $actionDanger = $action.' text-red-700 hover:text-red-800 focus-visible:ring-red-600 dark:text-red-400 dark:hover:text-red-300 dark:focus-visible:ring-red-400';

    $hasFilters = collect($filters)->contains(fn ($value) => $value !== '');

    // Data untuk dialog konfirmasi (ubah status / hapus).
    $payload = fn ($u) => [
        'name' => $u->name,
        'username' => $u->username,
        'statusUrl' => route('master.users.status', $u),
        'deleteUrl' => route('master.users.destroy', $u),
        'active' => (bool) $u->is_active,
        'activeSales' => $u->role === 'asm' ? (int) $u->active_sales_count : 0,
        'salesCount' => $u->role === 'asm' ? (int) $u->sales_count : 0,
    ];
@endphp

<x-master-layout title="Pengguna" :flash="false">
    <div x-data="{
            dialog: false,
            mode: 'status',
            target: { name: '', username: '', statusUrl: '', deleteUrl: '', active: true, activeSales: 0, salesCount: 0 },
            trigger: null,
            submitting: false,
            ask(mode, data, el) {
                this.mode = mode;
                this.target = data;
                this.trigger = el;
                this.submitting = false;
                this.dialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$focusDialog(() => this.$refs.dialog);
            },
            close() {
                if (! this.dialog || this.submitting) return;
                this.dialog = false;
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.trigger);
            },
            trap(e) {
                if (! this.$refs.dialog) return;
                const items = [...this.$refs.dialog.querySelectorAll('button:not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex=\'-1\'])')]
                    .filter(el => el.offsetParent !== null);
                if (! items.length) return;
                const first = items[0], last = items[items.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            },
         }"
         x-on:keydown.escape.window="close()">

        {{-- 1. Header band --}}
        <x-page-header title="Pengguna" subtitle="Kelola akun Area Sales Manager dan Logistik.">
            <x-slot:actions>
                <x-page-header-button :href="route('master.users.create')">Tambah Pengguna</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        {{-- 2-3. Alert & kartu statistik, menimpa header band --}}
        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total ASM</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ number_format($stats['asm'], 0, ',', '.') }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Semua area</p>
                </div>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total Logistik</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ number_format($stats['logistik'], 0, ',', '.') }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Semua area</p>
                </div>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Akun aktif</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ number_format($stats['active'], 0, ',', '.') }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">ASM dan Logistik</p>
                </div>
            </div>
        </x-page-overlap>

        {{-- 4. Kartu utama --}}
        <section aria-label="Daftar pengguna" class="{{ $card }} mt-6 p-4 sm:p-6">
            {{-- Filter (query string, bisa di-bookmark) --}}
            <form method="GET" action="{{ route('master.users.index') }}" role="search" aria-label="Filter pengguna"
                  class="flex flex-wrap items-end gap-3">
                <div class="w-full min-w-0 lg:max-w-md lg:flex-1">
                    <x-input-label for="filter-q" value="Cari" />
                    <x-text-input id="filter-q" type="search" name="q" :value="$filters['q']" class="mt-1.5 block w-full"
                                  placeholder="Cari nama, username, no HP..." autocomplete="off" />
                </div>
                <div class="w-[calc(50%-0.375rem)] sm:w-40">
                    <x-input-label for="filter-role" value="Role" />
                    <x-select-input id="filter-role" name="role" class="mt-1.5 block w-full">
                        <option value="">Semua</option>
                        <option value="asm" @selected($filters['role'] === 'asm')>ASM</option>
                        <option value="logistik" @selected($filters['role'] === 'logistik')>Logistik</option>
                    </x-select-input>
                </div>
                <div class="w-[calc(50%-0.375rem)] sm:w-40">
                    <x-input-label for="filter-status" value="Status" />
                    <x-select-input id="filter-status" name="status" class="mt-1.5 block w-full">
                        <option value="">Semua</option>
                        <option value="aktif" @selected($filters['status'] === 'aktif')>Aktif</option>
                        <option value="nonaktif" @selected($filters['status'] === 'nonaktif')>Nonaktif</option>
                    </x-select-input>
                </div>
                @if ($filters['area'] !== '')
                    {{-- Filter area (mis. dari halaman Area) tetap terbawa. --}}
                    <input type="hidden" name="area" value="{{ $filters['area'] }}">
                @endif
                <div class="flex w-full items-center gap-3 sm:w-auto">
                    <button type="submit" class="{{ $btnPrimary }} flex-1 sm:flex-none">Terapkan</button>
                    <a href="{{ route('master.users.index') }}"
                       class="inline-flex h-11 flex-1 items-center justify-center rounded-lg px-3 text-sm font-medium text-slate-700 hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:flex-none lg:h-10 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-100 dark:focus-visible:ring-blue-500">Reset</a>
                </div>
            </form>

            @if ($users->isEmpty())
                <div class="mt-6 border-t border-slate-200 px-4 py-12 text-center dark:border-slate-800">
                    @if ($totalUsers === 0)
                        <p class="text-sm text-slate-600 dark:text-slate-400">Belum ada akun.</p>
                        <a href="{{ route('master.users.create') }}" class="{{ $btnPrimary }} mt-4">Tambah Pengguna</a>
                    @else
                        <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada akun yang cocok dengan filter.</p>
                        @if ($hasFilters)
                            <a href="{{ route('master.users.index') }}" class="{{ $btnOutline }} mt-4">Reset filter</a>
                        @endif
                    @endif
                </div>
            @else
                {{-- Desktop & tablet (md ke atas): tabel. Scroll horizontal hanya di dalam kotak ini. --}}
                <div class="-mx-4 mt-6 hidden overflow-x-auto sm:-mx-6 md:block">
                    <table class="w-full min-w-[880px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <th scope="col" class="w-12 py-3 pl-6 pr-3">No</th>
                                <th scope="col" class="px-3 py-3">Nama</th>
                                <th scope="col" class="px-3 py-3">Username</th>
                                <th scope="col" class="px-3 py-3">No. HP</th>
                                <th scope="col" class="px-3 py-3">Area</th>
                                <th scope="col" class="px-3 py-3">Role</th>
                                <th scope="col" class="px-3 py-3">Status</th>
                                <th scope="col" class="py-3 pl-3 pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($users as $u)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="py-3 pl-6 pr-3 tabular-nums text-slate-500 dark:text-slate-400">{{ $users->firstItem() + $loop->index }}</td>
                                    <td class="min-w-[13rem] px-3 py-3">
                                        <div class="flex items-center gap-3">
                                            <span class="{{ $avatar }} h-8 w-8 text-xs" aria-hidden="true">{{ $u->initials() }}</span>
                                            <div class="min-w-0">
                                                <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $u->name }}</p>
                                                @if ($u->nickname)
                                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $u->nickname }}</p>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $u->username }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $u->phone ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $u->area?->name ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3">
                                        <span class="font-bold {{ $roleText[$u->role] ?? $roleText['asm'] }}">{{ $u->roleLabel() }}</span>
                                        @if ($u->isAsm())
                                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $u->sales_count }} sales</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $statusText($u->is_active) }}">{{ $u->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                        <div class="inline-flex items-center gap-4">
                                            <a href="{{ route('master.users.show', $u) }}" class="{{ $actionLink }}" aria-label="Detail {{ $u->username }}">Detail</a>
                                            <a href="{{ route('master.users.edit', $u) }}" class="{{ $actionLink }}" aria-label="Ubah {{ $u->username }}">Ubah</a>
                                            <button type="button" class="{{ $u->is_active ? $actionDanger : $actionLink }}"
                                                    aria-label="{{ ($u->is_active ? 'Nonaktifkan ' : 'Aktifkan ').$u->username }}"
                                                    x-on:click="ask('status', {{ Js::from($payload($u)) }}, $el)">
                                                {{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                            <button type="button" class="{{ $actionDanger }}"
                                                    aria-label="Hapus {{ $u->username }}"
                                                    x-on:click="ask('delete', {{ Js::from($payload($u)) }}, $el)">
                                                Hapus
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile (di bawah md): kartu --}}
                <ul class="mt-6 space-y-3 md:hidden">
                    @foreach ($users as $u)
                        <li class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/40">
                            <div class="flex items-start gap-3">
                                <span class="{{ $avatar }} h-10 w-10 text-sm" aria-hidden="true">{{ $u->initials() }}</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-3">
                                        <p class="min-w-0 break-words font-bold text-slate-900 dark:text-slate-100">{{ $u->name }}</p>
                                        <span class="shrink-0 text-sm font-bold {{ $statusText($u->is_active) }}">{{ $u->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                    </div>
                                    <p class="mt-0.5 text-sm">
                                        <span class="font-bold {{ $roleText[$u->role] ?? $roleText['asm'] }}">{{ $u->roleLabel() }}</span>
                                        @if ($u->isAsm())
                                            <span class="text-slate-500 dark:text-slate-400">· {{ $u->sales_count }} sales</span>
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <dl class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white text-sm dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">Username</dt>
                                    <dd class="min-w-0 break-all text-right text-slate-900 dark:text-slate-100">{{ $u->username }}</dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">No. HP</dt>
                                    <dd class="min-w-0 text-right text-slate-900 dark:text-slate-100">{{ $u->phone ?? '-' }}</dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">Area</dt>
                                    <dd class="min-w-0 break-words text-right text-slate-900 dark:text-slate-100">{{ $u->area?->name ?? '-' }}</dd>
                                </div>
                            </dl>

                            <div class="mt-2 flex flex-wrap items-center justify-end gap-x-4">
                                <a href="{{ route('master.users.show', $u) }}" class="{{ $actionLink }}" aria-label="Detail {{ $u->username }}">Detail</a>
                                <a href="{{ route('master.users.edit', $u) }}" class="{{ $actionLink }}" aria-label="Ubah {{ $u->username }}">Ubah</a>
                                <button type="button" class="{{ $u->is_active ? $actionDanger : $actionLink }}"
                                        aria-label="{{ ($u->is_active ? 'Nonaktifkan ' : 'Aktifkan ').$u->username }}"
                                        x-on:click="ask('status', {{ Js::from($payload($u)) }}, $el)">
                                    {{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                                <button type="button" class="{{ $actionDanger }}"
                                        aria-label="Hapus {{ $u->username }}"
                                        x-on:click="ask('delete', {{ Js::from($payload($u)) }}, $el)">
                                    Hapus
                                </button>
                            </div>
                        </li>
                    @endforeach
                </ul>

                {{-- Ringkasan & paginasi --}}
                <div class="-mx-4 mt-6 space-y-4 border-t border-slate-200 px-4 pt-4 sm:-mx-6 sm:px-6 dark:border-slate-800">
                    <p class="text-sm text-slate-600 dark:text-slate-400" aria-live="polite">
                        Menampilkan {{ number_format($users->total(), 0, ',', '.') }} dari {{ number_format($totalUsers, 0, ',', '.') }} pengguna
                    </p>
                    {{ $users->onEachSide(1)->links('pagination.master') }}
                </div>
            @endif
        </section>

        {{-- 5. Dialog konfirmasi (ubah status / hapus) --}}
        @include('master.users._confirm-dialog')
    </div>
</x-master-layout>
