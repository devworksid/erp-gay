{{--
    Detail pengajuan cuti/sakit/izin.
    Variabel: $leave (LeaveRequest), $workDays, $totalDays
--}}
@php
    use App\Enums\LeaveStatus;
    use Carbon\CarbonImmutable;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $tz = 'Asia/Jakarta';
    
    $dateLabel = fn ($dt) => $dt instanceof \DateTimeInterface 
        ? CarbonImmutable::instance($dt)->setTimezone($tz)->locale('id')->isoFormat('D MMMM YYYY')
        : '-';
    
    $dateTimeLabel = fn ($dt) => $dt instanceof \DateTimeInterface 
        ? CarbonImmutable::instance($dt)->setTimezone($tz)->locale('id')->isoFormat('D MMMM YYYY, HH:mm')
        : '-';
    
    $rangeLabel = $leave->start_date->toDateString() === $leave->end_date->toDateString()
        ? $dateLabel($leave->start_date)
        : $dateLabel($leave->start_date) . ' – ' . $dateLabel($leave->end_date);
    
    $canCancel = $leave->status === LeaveStatus::Pending;
@endphp

<x-asm-layout title="Detail Pengajuan" :flash="false">
    <x-page-header label="PENGAJUAN" title="Detail Pengajuan" subtitle="Detail pengajuan cuti/sakit/izin." />

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        {{-- Detail pengajuan --}}
        <section class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Detail Pengajuan</h2>
                        <p class="mt-1 text-sm font-semibold {{ $leave->status->textClass() }}">{{ $leave->status->label() }}</p>
                    </div>
                    @if ($canCancel)
                        <button type="button" x-on:click="$dispatch('open-cancel-modal')"
                                class="rounded-lg border border-red-300 bg-white px-3 py-1.5 text-sm font-semibold text-red-700 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 dark:border-red-800 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-red-950">
                            Batalkan
                        </button>
                    @endif
                </div>
            </div>

            <dl class="divide-y divide-slate-100 dark:divide-slate-800">
                <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                    <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Jenis</dt>
                    <dd class="mt-1 text-sm font-semibold {{ $leave->type->textClass() }} sm:col-span-2 sm:mt-0">{{ $leave->type->label() }}</dd>
                </div>
                <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                    <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Tanggal</dt>
                    <dd class="mt-1 text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">
                        {{ $rangeLabel }}
                        <span class="font-normal text-slate-600 dark:text-slate-400">
                            ({{ $workDays }} hari kerja{{ $totalDays !== $workDays ? ' dari '.$totalDays.' hari' : '' }})
                        </span>
                    </dd>
                </div>
                <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                    <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Alasan</dt>
                    <dd class="mt-1 whitespace-pre-line text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">{{ $leave->reason }}</dd>
                </div>
                @if ($leave->attachment_path)
                    <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Lampiran</dt>
                        <dd class="mt-1 text-sm sm:col-span-2 sm:mt-0">
                            @if (Str::endsWith($leave->attachment_path, ['.jpg', '.jpeg', '.png']))
                                <button type="button" x-on:click="$dispatch('open-photo-modal')"
                                        class="rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300">
                                    Lihat foto
                                </button>
                            @else
                                <a href="{{ route('private.files.show', ['path' => $leave->attachment_path]) }}" target="_blank" rel="noopener"
                                   class="rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300">
                                    Lihat PDF
                                </a>
                            @endif
                        </dd>
                    </div>
                @endif
                <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                    <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Diajukan</dt>
                    <dd class="mt-1 text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">{{ $dateTimeLabel($leave->created_at) }} WIB</dd>
                </div>
            </dl>
        </section>

        {{-- Riwayat proses --}}
        @if ($leave->status !== LeaveStatus::Pending)
            <section class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Riwayat Proses</h2>
                </div>

                <dl class="divide-y divide-slate-100 dark:divide-slate-800">
                    <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Status</dt>
                        <dd class="mt-1 text-sm font-semibold {{ $leave->status->textClass() }} sm:col-span-2 sm:mt-0">{{ $leave->status->label() }}</dd>
                    </div>
                    @if ($leave->approver)
                        <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                            <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Diproses oleh</dt>
                            <dd class="mt-1 text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">{{ $leave->approver->name }}</dd>
                        </div>
                    @endif
                    @if ($leave->decided_at)
                        <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                            <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Waktu proses</dt>
                            <dd class="mt-1 text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">{{ $dateTimeLabel($leave->decided_at) }} WIB</dd>
                        </div>
                    @endif
                    @if ($leave->cancelled_at)
                        <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                            <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Waktu pembatalan</dt>
                            <dd class="mt-1 text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">{{ $dateTimeLabel($leave->cancelled_at) }} WIB</dd>
                        </div>
                    @endif
                    @if ($leave->status === LeaveStatus::Rejected && $leave->rejection_note)
                        <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                            <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Catatan penolakan</dt>
                            <dd class="mt-1 whitespace-pre-line text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">{{ $leave->rejection_note }}</dd>
                        </div>
                    @endif
                </dl>
            </section>
        @endif

        {{-- Tombol kembali --}}
        <div>
            <a href="{{ route('asm.pengajuan.index') }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-700 hover:text-slate-900 dark:text-slate-300 dark:hover:text-slate-100">
                <x-icon name="arrow-left" class="size-4" />
                Kembali ke daftar
            </a>
        </div>
    </x-page-overlap>

    {{-- Modal foto --}}
    @if ($leave->attachment_path && Str::endsWith($leave->attachment_path, ['.jpg', '.jpeg', '.png']))
        <div x-data="{ open: false }"
             x-on:open-photo-modal.window="open = true"
             x-on:keydown.escape.window="open = false"
             x-show="open"
             class="fixed inset-0 z-50 overflow-y-auto"
             style="display: none;">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div x-on:click="open = false" class="fixed inset-0 bg-black/50 transition-opacity"></div>
                <div class="relative max-w-4xl rounded-xl bg-white shadow-xl dark:bg-slate-900">
                    <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4 dark:border-slate-800">
                        <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100">Lampiran</h3>
                        <button type="button" x-on:click="open = false" class="rounded p-1 hover:bg-slate-100 dark:hover:bg-slate-800">
                            <x-icon name="x-mark" class="size-5" />
                        </button>
                    </div>
                    <div class="p-6">
                        <img src="{{ route('private.files.show', ['path' => $leave->attachment_path]) }}" alt="Lampiran" class="max-h-[70vh] w-full object-contain">
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal konfirmasi batalkan --}}
    @if ($canCancel)
        <div x-data="{ open: false }"
             x-on:open-cancel-modal.window="open = true"
             x-on:keydown.escape.window="open = false"
             x-show="open"
             class="fixed inset-0 z-50 overflow-y-auto"
             style="display: none;">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div x-on:click="open = false" class="fixed inset-0 bg-black/50 transition-opacity"></div>
                <div class="relative w-full max-w-md rounded-xl bg-white shadow-xl dark:bg-slate-900">
                    <div class="p-6">
                        <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100">Batalkan Pengajuan?</h3>
                        <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                            Pengajuan yang dibatalkan tidak dapat diajukan kembali. Anda harus membuat pengajuan baru jika diperlukan.
                        </p>
                        <form method="POST" action="{{ route('asm.pengajuan.cancel', $leave) }}" class="mt-6 flex gap-3">
                            @csrf
                            <button type="submit" class="flex-1 rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-700">
                                Ya, Batalkan
                            </button>
                            <button type="button" x-on:click="open = false" class="flex-1 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700">
                                Tidak
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endif
</x-asm-layout>
