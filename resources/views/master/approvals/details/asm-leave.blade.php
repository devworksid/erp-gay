{{-- Detail pengajuan cuti/sakit/izin ASM. $subject = App\Models\LeaveRequest, $detail dari handler. --}}
@php
    /** @var \App\Models\LeaveRequest $subject */
    $range = \App\Services\MasterDashboardService::rangeLabel($subject->start_date, $subject->end_date);
@endphp

<section aria-labelledby="detail-leave" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-leave" class="{{ $cardTitle }}">Detail pengajuan</h2>
    </div>
    <dl class="{{ $dl }}">
        <div><dt class="{{ $dt }}">Jenis</dt><dd class="{{ $dd }}">{{ $subject->type->label() }}</dd></div>
        <div><dt class="{{ $dt }}">ASM</dt><dd class="{{ $dd }}">{{ $subject->user?->name ?? '-' }}
            @if ($subject->user?->username)<span class="font-normal {{ $muted }}">{{ '@'.$subject->user->username }}</span>@endif</dd></div>
        <div>
            <dt class="{{ $dt }}">Tanggal</dt>
            <dd class="{{ $dd }}">{{ $range }}
                <span class="font-normal {{ $muted }}">({{ $detail['workDays'] }} hari kerja{{ $detail['days'] !== $detail['workDays'] ? ' dari '.$detail['days'].' hari' : '' }})</span>
            </dd>
        </div>
        <div>
            <dt class="{{ $dt }}">Lampiran</dt>
            <dd class="{{ $dd }}">
                @if ($detail['attachmentUrl'])
                    <a href="{{ $detail['attachmentUrl'] }}" target="_blank" rel="noopener"
                       class="rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300">Lihat lampiran</a>
                @else
                    <span class="font-normal {{ $muted }}">Tidak ada</span>
                @endif
            </dd>
        </div>
        <div class="sm:col-span-2"><dt class="{{ $dt }}">Alasan</dt><dd class="{{ $dd }} whitespace-pre-line font-normal">{{ $subject->reason }}</dd></div>
    </dl>
    <p class="border-t border-slate-200 px-5 py-3 text-sm text-slate-700 dark:border-slate-800 dark:text-slate-300">
        Area yang dipegang: {{ $detail['heldAreas'] !== [] ? implode(', ', $detail['heldAreas']) : ($subject->user?->area?->name ?? 'Belum ada area') }}
    </p>
</section>
