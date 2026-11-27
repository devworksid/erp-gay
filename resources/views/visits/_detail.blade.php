{{--
    Detail kunjungan BERSAMA (ASM & master): header, ringkasan, foto check-in & foto tambahan (klik untuk
    memperbesar di dialog), peta kecil titik check-in vs titik outlet, task terkait. Read-only.
    Variabel: $visit (dengan outlet, user, area, task, photos), $backUrl, $reportUrl (opsional).
--}}
@php
    use App\Enums\VisitStatus;
    use App\Models\ConsignmentDocument;
    use App\Models\Visit;
    use App\Services\VisitService;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $roleLabel = $visit->user?->roleLabel();
    $row = 'flex justify-between gap-4 px-4 py-2.5 sm:px-5';
    $dt = 'shrink-0 text-slate-500 dark:text-slate-400';
    $dd = 'min-w-0 break-words text-right text-slate-900 dark:text-slate-100';
    $outlet = $visit->outlet;
    $date = $visit->check_in_at->copy()->setTimezone(Visit::TIMEZONE)->locale('id')->isoFormat('dddd, D MMMM YYYY');

    $photos = collect([['url' => $visit->check_in_photo_url, 'label' => 'Foto check-in']])
        ->merge($visit->photos->values()->map(fn ($p, $i) => ['url' => $p->url, 'label' => 'Foto tambahan '.($i + 1)]))
        ->values();

    $mapConfig = [
        'outlet' => $outlet && $outlet->latitude !== null && $outlet->longitude !== null
            ? ['lat' => (float) $outlet->latitude, 'lng' => (float) $outlet->longitude] : null,
        'outletName' => $outlet?->name,
        'checkIn' => ['lat' => $visit->check_in_latitude, 'lng' => $visit->check_in_longitude],
        'maxDistance' => VisitService::maxDistance(),
    ];
@endphp

    <div x-data="{
            viewer: false,
            photo: { url: '', label: '' },
            trigger: null,
            open(p, el) { this.photo = p; this.trigger = el; this.viewer = true; document.documentElement.classList.add('overflow-hidden'); this.$focusDialog(() => this.$refs.viewer); },
            close() { if (! this.viewer) return; this.viewer = false; document.documentElement.classList.remove('overflow-hidden'); this.$focusSafely(this.trigger); },
         }" x-on:keydown.escape.window="close()">
        <x-page-header label="KUNJUNGAN" :title="$outlet?->name ?? 'Detail Kunjungan'" :subtitle="$date">
            <x-slot:actions>
                @if ($reportUrl ?? null)
                    <x-page-header-button :href="$reportUrl">Isi Laporan &amp; Selesai</x-page-header-button>
                @endif
                <x-page-header-button variant="outline" :href="$backUrl">Kembali</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                {{-- Ringkasan --}}
                <section aria-labelledby="summary-title" class="{{ $card }}">
                    <h2 id="summary-title" class="border-b border-slate-200 px-4 py-3 text-base font-semibold text-slate-900 sm:px-5 dark:border-slate-800 dark:text-slate-100">Ringkasan</h2>
                    <dl class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Outlet</dt><dd class="{{ $dd }}">{{ $outlet?->name }} <span class="text-slate-500 dark:text-slate-400">{{ $outlet?->code }}</span></dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Area</dt><dd class="{{ $dd }}">{{ $visit->area?->name }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Dikunjungi oleh</dt><dd class="{{ $dd }}">{{ $visit->user?->name }}{{ $roleLabel ? ' ('.$roleLabel.')' : '' }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Status</dt><dd class="{{ $dd }} font-bold {{ $visit->status->textClass() }}">{{ $visit->status_label }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Check-in</dt><dd class="{{ $dd }} tabular-nums">{{ Visit::clock($visit->check_in_at) }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Selesai</dt><dd class="{{ $dd }} tabular-nums">{{ Visit::clock($visit->check_out_at) ?? '-' }}</dd></div>
                        @if ($visit->status !== VisitStatus::Dibatalkan)
                            <div class="{{ $row }}"><dt class="{{ $dt }}">Durasi</dt><dd class="{{ $dd }}">{{ $visit->duration_label }}</dd></div>
                        @endif
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Hasil</dt><dd class="{{ $dd }} font-bold {{ $visit->result?->textClass() }}">{{ $visit->result_label }}</dd></div>
                        @if ($visit->relationLoaded('orders') && $visit->orders->isNotEmpty())
                            <div class="{{ $row }}">
                                <dt class="{{ $dt }}">Order</dt>
                                <dd class="{{ $dd }} space-y-0.5">
                                    @foreach ($visit->orders->sortBy('id') as $o)
                                        <span class="block">
                                            @if (request()->routeIs('asm.*') && $o->created_by === auth()->id())
                                                <a href="{{ route('asm.orders.show', $o->id) }}" class="rounded font-semibold tabular-nums text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:focus-visible:ring-blue-500">{{ $o->number }}</a>
                                            @else
                                                <span class="font-semibold tabular-nums">{{ $o->number }}</span>
                                            @endif
                                            · <span class="tabular-nums">{{ \App\Models\Order::rupiah($o->total) }}</span>
                                            <span class="block text-xs font-bold {{ $o->status->textClass() }}">{{ $o->status->label() }}</span>
                                        </span>
                                    @endforeach
                                </dd>
                            </div>
                        @endif
                        @if ($visit->relationLoaded('consignmentDocuments') && $visit->consignmentDocuments->isNotEmpty())
                            <div class="{{ $row }}">
                                <dt class="{{ $dt }}">Konsinyasi</dt>
                                <dd class="{{ $dd }} space-y-0.5">
                                    @foreach ($visit->consignmentDocuments->sortBy('id') as $d)
                                        <span class="block">
                                            @if (request()->routeIs('asm.*') && $d->created_by === auth()->id())
                                                <a href="{{ route('asm.consignments.documents.show', $d->id) }}" class="rounded font-semibold tabular-nums text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:focus-visible:ring-blue-500">{{ $d->number }}</a>
                                            @else
                                                <span class="font-semibold tabular-nums">{{ $d->number }}</span>
                                            @endif
                                            · <span class="tabular-nums">{{ ConsignmentDocument::rupiah($d->total) }}</span>
                                            <span class="block text-xs font-bold {{ $d->type->textClass() }}">{{ $d->type_label }}</span>
                                            <span class="block text-xs font-bold {{ $d->status->textClass() }}">{{ $d->status_label }}</span>
                                        </span>
                                    @endforeach
                                </dd>
                            </div>
                        @endif
                        @if ($visit->relationLoaded('consignmentPayments') && $visit->consignmentPayments->isNotEmpty())
                            <div class="{{ $row }}">
                                <dt class="{{ $dt }}">Pembayaran</dt>
                                <dd class="{{ $dd }} space-y-0.5">
                                    @foreach ($visit->consignmentPayments->sortBy('id') as $p)
                                        <span class="block">
                                            @if (request()->routeIs('asm.*') && $p->created_by === auth()->id())
                                                <a href="{{ route('asm.consignments.payments.show', $p->id) }}" class="rounded font-semibold tabular-nums text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:focus-visible:ring-blue-500">{{ $p->number }}</a>
                                            @else
                                                <span class="font-semibold tabular-nums">{{ $p->number }}</span>
                                            @endif
                                            · <span class="tabular-nums">{{ ConsignmentDocument::rupiah($p->amount) }}</span>
                                            <span class="block text-xs font-bold {{ $p->status->textClass() }}">{{ $p->status_label }}</span>
                                        </span>
                                    @endforeach
                                </dd>
                            </div>
                        @endif
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Catatan</dt><dd class="{{ $dd }}">{{ $visit->notes ?: '-' }}</dd></div>
                        @if ($visit->cancel_reason)
                            <div class="{{ $row }}"><dt class="{{ $dt }}">Alasan batal</dt><dd class="{{ $dd }}">{{ $visit->cancel_reason }}</dd></div>
                        @endif
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Jarak ke outlet</dt>
                            <dd class="{{ $dd }}">
                                @if ($visit->no_outlet_location)
                                    <span class="font-medium text-amber-700 dark:text-amber-400">Tanpa titik lokasi</span>
                                @else
                                    {{ Visit::formatDistance($visit->check_in_distance) }}
                                    @if ($visit->outside_radius)
                                        <span class="block text-xs font-medium text-amber-700 dark:text-amber-400">Di luar radius</span>
                                    @endif
                                @endif
                            </dd>
                        </div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Akurasi GPS</dt><dd class="{{ $dd }}">±{{ (int) round($visit->check_in_accuracy) }} m</dd></div>
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Task terkait</dt>
                            <dd class="{{ $dd }}">
                                @if ($visit->task)
                                    Urutan {{ $visit->task->sequence ?? '-' }} · <span class="font-bold {{ $visit->task->effective_status->textClass() }}">{{ $visit->task->effective_status_label }}</span>
                                @else
                                    Tanpa task
                                @endif
                            </dd>
                        </div>
                    </dl>
                </section>

                {{-- Peta --}}
                <section aria-labelledby="map-title" class="{{ $card }} overflow-hidden" x-data="visitMap(@js($mapConfig))">
                    <div class="border-b border-slate-200 px-4 py-3 sm:px-5 dark:border-slate-800">
                        <h2 id="map-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Lokasi</h2>
                        <p class="mt-0.5 flex flex-wrap gap-x-4 text-xs text-slate-600 dark:text-slate-400">
                            <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-blue-900" aria-hidden="true"></span>Titik outlet</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-emerald-600" aria-hidden="true"></span>Titik check-in</span>
                        </p>
                    </div>
                    <div class="relative h-64 lg:h-[22rem]">
                        <div x-ref="map" class="absolute inset-0 z-0" role="img" aria-label="Peta titik check-in dan titik outlet"></div>
                        <div x-cloak x-show="mapError" x-text="mapError" class="absolute inset-0 z-[1000] flex items-center justify-center bg-slate-50 text-sm text-red-700 dark:bg-slate-900 dark:text-red-400"></div>
                    </div>
                </section>
            </div>

            {{-- Foto --}}
            <section aria-labelledby="photos-title" class="{{ $card }} p-4 sm:p-5">
                <h2 id="photos-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Foto</h2>
                <ul class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ($photos as $p)
                        <li>
                            <button type="button" x-on:click="open({{ Js::from($p) }}, $el)" aria-label="Perbesar {{ $p['label'] }}"
                                    class="block w-full overflow-hidden rounded-lg border border-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:border-slate-800 dark:focus-visible:ring-blue-500">
                                <img src="{{ $p['url'] }}" alt="{{ $p['label'] }}" loading="lazy" class="aspect-square w-full bg-slate-100 object-cover dark:bg-slate-800">
                            </button>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $p['label'] }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        </x-page-overlap>

        {{-- Dialog foto besar --}}
        <div x-cloak x-show="viewer" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div x-show="viewer" x-on:click="close()" aria-hidden="true" class="absolute inset-0 bg-slate-900/80"></div>
            <div x-ref="viewer" x-show="viewer" role="dialog" aria-modal="true" aria-labelledby="viewer-title" tabindex="-1"
                 class="relative w-full max-w-3xl rounded-xl bg-white p-3 shadow-sm dark:bg-slate-900">
                <div class="mb-2 flex items-center justify-between gap-3">
                    <h2 id="viewer-title" class="text-sm font-semibold text-slate-900 dark:text-slate-100" x-text="photo.label"></h2>
                    <button type="button" x-on:click="close()" data-dialog-autofocus
                            class="inline-flex min-h-[44px] items-center rounded px-2 text-sm font-semibold text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:focus-visible:ring-blue-500">Tutup</button>
                </div>
                <img x-bind:src="photo.url" x-bind:alt="photo.label" class="max-h-[75vh] w-full rounded-lg object-contain">
            </div>
        </div>
    </div>
