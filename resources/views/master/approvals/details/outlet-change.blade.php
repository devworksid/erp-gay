{{-- Detail pengajuan perubahan data outlet. $subject = OutletChangeRequest, $detail: rows, location. --}}
@php
    use App\Enums\OutletType;
    use App\Models\Attendance;

    $outlet = $subject->outlet;
    // Nilai untuk tampilan (tipe -> label).
    $show = fn (string $field, ?string $v) => $v === null ? '-' : ($field === 'type' ? (OutletType::tryFrom($v)?->label() ?? $v) : $v);
    $th = 'px-3 py-3 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
    $driftNote = 'mt-1 block text-xs font-normal text-amber-700 dark:text-amber-400';
    $mapLink = 'rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300';
    $location = $detail['location'];
    $mapUrl = fn (?array $p) => $p && $p['lat'] !== null && $p['lng'] !== null ? Attendance::mapUrl((float) $p['lat'], (float) $p['lng']) : null;
@endphp

{{-- Info outlet --}}
<section aria-labelledby="detail-outlet" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-outlet" class="{{ $cardTitle }}">Outlet</h2>
    </div>
    <dl class="{{ $dl }}">
        <div><dt class="{{ $dt }}">Kode</dt><dd class="{{ $dd }}">{{ $outlet?->code ?? '-' }}</dd></div>
        <div>
            <dt class="{{ $dt }}">Nama</dt>
            <dd class="{{ $dd }}">
                @if ($outlet && ! $outlet->trashed())
                    <a href="{{ route('master.outlets.show', $outlet) }}" class="{{ $mapLink }}">{{ $outlet->name }}</a>
                @else
                    {{ $outlet?->name ?? '-' }} <span class="font-normal {{ $muted }}">(dihapus)</span>
                @endif
            </dd>
        </div>
        <div><dt class="{{ $dt }}">Area</dt><dd class="{{ $dd }}">{{ $outlet?->area?->name ?? '-' }}</dd></div>
    </dl>
</section>

{{-- Perubahan --}}
<section aria-labelledby="detail-changes" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-changes" class="{{ $cardTitle }}">Data yang diubah</h2>
        <p class="mt-0.5 text-sm {{ $muted }}">{{ count($detail['rows']) }} data diubah.</p>
    </div>

    {{-- Desktop: tabel --}}
    <div class="hidden md:block">
        <table class="w-full table-fixed text-left text-sm" data-testid="changes-table">
            <thead>
                <tr class="border-b border-slate-200 dark:border-slate-800">
                    <th scope="col" class="{{ $th }} w-1/4 pl-5">Data</th>
                    <th scope="col" class="{{ $th }}">Saat ini</th>
                    <th scope="col" class="{{ $th }} pr-5">Diajukan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($detail['rows'] as $row)
                    <tr class="align-top">
                        <th scope="row" class="py-3 pl-5 pr-3 font-medium text-slate-700 dark:text-slate-300">{{ $row['label'] }}</th>
                        <td class="break-words px-3 py-3 text-slate-700 dark:text-slate-300">
                            {{ $show($row['field'], $row['current']) }}
                            @if ($subject->isPending() && $row['drifted'])
                                <span class="{{ $driftNote }}">Data ini sudah berubah sejak diajukan.</span>
                            @endif
                        </td>
                        <td class="break-words py-3 pl-3 pr-5 font-semibold text-slate-900 dark:text-slate-100">{{ $show($row['field'], $row['new']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Mobile: daftar bertumpuk --}}
    <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
        @foreach ($detail['rows'] as $row)
            <li class="px-5 py-3 text-sm">
                <p class="font-medium text-slate-700 dark:text-slate-300">{{ $row['label'] }}</p>
                <p class="mt-1 break-words text-slate-600 dark:text-slate-400"><span class="{{ $muted }}">Saat ini:</span> {{ $show($row['field'], $row['current']) }}</p>
                @if ($subject->isPending() && $row['drifted'])
                    <span class="{{ $driftNote }}">Data ini sudah berubah sejak diajukan.</span>
                @endif
                <p class="mt-1 break-words font-semibold text-slate-900 dark:text-slate-100"><span class="font-normal {{ $muted }}">Diajukan:</span> {{ $show($row['field'], $row['new']) }}</p>
            </li>
        @endforeach
    </ul>

    @if ($location)
        <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
            <p class="flex flex-wrap gap-x-4 text-sm">
                @if ($mapUrl($location['old']))
                    <a href="{{ $mapUrl($location['old']) }}" target="_blank" rel="noopener" class="{{ $mapLink }} inline-flex min-h-[44px] items-center sm:min-h-0">Lokasi lama</a>
                @else
                    <span class="{{ $muted }}">Lokasi lama belum ada</span>
                @endif
                @if ($mapUrl($location['new']))
                    <a href="{{ $mapUrl($location['new']) }}" target="_blank" rel="noopener" class="{{ $mapLink }} inline-flex min-h-[44px] items-center sm:min-h-0">Lokasi baru</a>
                @endif
            </p>
            @if ($mapUrl($location['new']))
                <div class="mt-3 overflow-hidden rounded-lg border border-slate-200 dark:border-slate-800">
                    <x-google-map-embed :lat="$location['new']['lat']" :lng="$location['new']['lng']" :label="'Lokasi baru '.($outlet?->name ?? 'outlet')" />
                </div>
            @endif
        </div>
    @endif

    <dl class="{{ $dl }} border-t border-slate-200 dark:border-slate-800">
        <div class="sm:col-span-2"><dt class="{{ $dt }}">Alasan</dt><dd class="{{ $dd }} whitespace-pre-line font-normal">{{ $subject->reason ?: '-' }}</dd></div>
        <div><dt class="{{ $dt }}">Diajukan oleh</dt><dd class="{{ $dd }}">{{ $subject->submitter?->name ?? '-' }}
            @if ($subject->submitter)<span class="font-normal {{ $muted }}">({{ $subject->submitter->roleLabel() }}) · {{ $dateTime($subject->created_at) }}</span>@endif</dd></div>
    </dl>
</section>
