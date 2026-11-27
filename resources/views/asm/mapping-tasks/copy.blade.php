{{--
    Salin Jadwal: salin task (sales + outlet + urutan + catatan) dari satu tanggal ke tanggal lain.
    Form GET (dari & ke tanggal) dikirim ulang otomatis untuk memperbarui pratinjau.
    Hanya task yang masih valid yang disalin (outlet aktif, masih di area sales pada tanggal tujuan,
    belum ada). Task dibatalkan tidak ikut.
    Variabel: $from, $to, $fromLabel, $toLabel, $salesOptions, $sourceCounts (sales_id => jumlah),
    $preview (sales_id => {source, valid, skipped[]}), $defaultIds.
--}}
@php
    use App\Models\DailyTask;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $btnPrimary = 'inline-flex h-11 w-full items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-11 w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    $sameDate = $from === $to;
    $checked = collect(old('sales_ids', $defaultIds))->map(fn ($id) => (int) $id)->all();
    $backUrl = route('asm.mapping-tasks.index', $from === DailyTask::today() ? [] : ['date' => $from]);
@endphp

<x-asm-layout title="Salin Jadwal" :breadcrumbs="[
    ['label' => 'Mapping Task', 'url' => route('asm.mapping-tasks.index')],
    ['label' => 'Salin Jadwal'],
]" :flash="false">
    <x-page-header label="PENUGASAN" title="Salin Jadwal" subtitle="Salin task kunjungan dari satu tanggal ke tanggal lain.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="$backUrl">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        {{-- Tanggal (GET, untuk pratinjau) --}}
        <section aria-labelledby="copy-dates-heading" class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                <h2 id="copy-dates-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Tanggal</h2>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Task dibatalkan tidak ikut disalin.</p>
            </div>
            <form method="GET" action="{{ route('asm.mapping-tasks.copy') }}"
                  x-data="{ submitting: false }"
                  x-on:change="if (! submitting && $event.target.value) { submitting = true; $el.requestSubmit(); }"
                  x-on:pageshow.window="submitting = false"
                  class="grid grid-cols-1 gap-5 p-5 sm:p-6 md:grid-cols-2">
                <div class="min-w-0">
                    <x-input-label for="copy-from" value="Dari tanggal" />
                    <x-text-input id="copy-from" type="date" name="from" class="mt-1.5 block w-full" :value="$from" required />
                    <p class="{{ $hint }}">{{ $fromLabel }}</p>
                </div>
                <div class="min-w-0">
                    <x-input-label for="copy-to" value="Ke tanggal" />
                    <x-text-input id="copy-to" type="date" name="to" class="mt-1.5 block w-full" :value="$to" :min="DailyTask::today()" required />
                    <p class="{{ $hint }}">{{ $toLabel }}. Minimal hari ini, tidak sama dengan tanggal asal.</p>
                </div>
                <noscript><button type="submit" class="{{ $btnOutline }}">Perbarui pratinjau</button></noscript>
            </form>
        </section>

        @if ($sameDate)
            <p role="alert" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">Tanggal tujuan tidak boleh sama dengan tanggal asal.</p>
        @endif

        {{-- Sales & pratinjau (POST) --}}
        <form method="POST" action="{{ route('asm.mapping-tasks.copy.store') }}" novalidate
              x-data="{ count: {{ count($checked) }}, submitting: false }"
              x-on:change="count = $el.querySelectorAll('input[name=\'sales_ids[]\']:checked').length"
              x-on:submit="submitting = true" x-on:pageshow.window="submitting = false">
            @csrf
            <input type="hidden" name="from" value="{{ $from }}">
            <input type="hidden" name="to" value="{{ $to }}">

            <section aria-labelledby="copy-sales-heading" class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                    <h2 id="copy-sales-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Sales</h2>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Pratinjau jumlah task yang akan disalin ke {{ $toLabel }}.</p>
                </div>

                @foreach (['from', 'to', 'sales_ids', 'sales_ids.*'] as $field)
                    <x-input-error :messages="$errors->get($field)" class="mx-5 mt-4 sm:mx-6" />
                @endforeach

                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($salesOptions as $s)
                        @php
                            $source = (int) ($sourceCounts[$s->id] ?? 0);
                            $row = $preview[$s->id] ?? null;
                        @endphp
                        <li>
                            <label @class([
                                'flex items-start gap-3 px-5 py-3 sm:px-6',
                                'cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50' => $source > 0,
                                'cursor-not-allowed opacity-60' => $source === 0,
                            ])>
                                <input type="checkbox" name="sales_ids[]" value="{{ $s->id }}" @checked($source > 0 && in_array($s->id, $checked, true)) @disabled($source === 0)
                                       class="mt-1 h-5 w-5 shrink-0 rounded border-slate-300 text-blue-800 focus:ring-blue-700 disabled:cursor-not-allowed dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500">
                                <span class="min-w-0 flex-1">
                                    <span class="flex flex-wrap items-baseline justify-between gap-x-3">
                                        <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $s->name }}</span>
                                        <span class="text-sm tabular-nums text-slate-600 dark:text-slate-400">
                                            @if ($source === 0)
                                                Tidak ada task
                                            @elseif ($row)
                                                <span class="font-bold text-emerald-700 dark:text-emerald-400">{{ $row['valid'] }} disalin</span>
                                                dari {{ $source }} task
                                            @else
                                                {{ $source }} task
                                            @endif
                                        </span>
                                    </span>
                                    @if ($row && $row['skipped'] !== [])
                                        <span class="mt-0.5 block break-words text-xs text-amber-700 dark:text-amber-400">
                                            Dilewati: {{ collect($row['skipped'])->map(fn ($i) => $i['outlet'].' ('.$i['reason'].')')->join(', ') }}
                                        </span>
                                    @endif
                                </span>
                            </label>
                        </li>
                    @endforeach
                </ul>

                @if ($defaultIds === [])
                    <p class="border-t border-slate-200 px-5 py-6 text-center text-sm text-slate-600 sm:px-6 dark:border-slate-800 dark:text-slate-400">Tidak ada task pada {{ $fromLabel }} untuk disalin.</p>
                @endif

                <div class="flex flex-col gap-3 rounded-b-xl border-t border-slate-200 px-5 py-4 sm:px-6 md:flex-row md:items-center md:justify-between dark:border-slate-800">
                    <p class="text-sm font-medium text-slate-700 dark:text-slate-300" aria-live="polite"><span x-text="count">{{ count($checked) }}</span> sales dipilih</p>
                    <div class="flex flex-col-reverse gap-3 md:flex-row">
                        <a href="{{ $backUrl }}" class="{{ $btnOutline }}">Batal</a>
                        <button type="submit" class="{{ $btnPrimary }}" @disabled($sameDate || $defaultIds === []) x-bind:disabled="submitting || count === 0 || @js($sameDate || $defaultIds === [])">
                            <span x-text="submitting ? 'Menyalin...' : 'Salin jadwal'">Salin jadwal</span>
                        </button>
                    </div>
                </div>
            </section>
        </form>
    </x-page-overlap>
</x-asm-layout>
