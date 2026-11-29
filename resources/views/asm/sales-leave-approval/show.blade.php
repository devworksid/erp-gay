{{--
    Detail pengajuan cuti/sakit/izin Sales untuk persetujuan ASM.
    Variabel: $leave, $workDays, $totalDays, $attachmentPath, $recentLeaves, $totalDaysThisYear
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
    
    $canDecide = $leave->status === LeaveStatus::Pending;
    $fromApproval = request()->query('from') === 'approval';
    $backUrl = $fromApproval ? route('asm.approvals.index') : route('asm.pengajuan-sales.show', $leave);
@endphp

<x-asm-layout title="Detail Pengajuan Sales" :flash="false">
    <div class="mb-4">
        <a href="{{ $backUrl }}" class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-500 dark:text-slate-300 dark:hover:bg-slate-800">
            <x-icon name="arrow-left" class="size-5" />
            Kembali
        </a>
    </div>

    <x-page-header label="PERSETUJUAN" title="Detail Pengajuan Sales" subtitle="Tinjau pengajuan cuti/sakit/izin dari Sales." />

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
                    @if ($canDecide)
                        <div class="flex gap-2">
                            <button type="button" x-on:click="$dispatch('open-reject-modal')"
                                    class="rounded-lg border border-red-300 bg-white px-3 py-1.5 text-sm font-semibold text-red-700 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 dark:border-red-800 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-red-950">
                                Tolak
                            </button>
                            <button type="button" x-on:click="$dispatch('open-approve-modal')"
                                    class="rounded-lg bg-emerald-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:bg-emerald-600 dark:hover:bg-emerald-700">
                                Setujui
                            </button>
                        </div>
                    @endif
                </div>
            </div>

            <dl class="divide-y divide-slate-100 dark:divide-slate-800">
                <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                    <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Sales</dt>
                    <dd class="mt-1 text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">
                        <div class="font-semibold">{{ $leave->user?->name ?? '-' }}</div>
                        @if ($leave->user?->area)
                            <div class="mt-0.5 text-slate-600 dark:text-slate-400">{{ $leave->user->area->name }}</div>
                        @endif
                    </dd>
                </div>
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
                @if ($attachmentPath)
                    <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Lampiran</dt>
                        <dd class="mt-1 text-sm sm:col-span-2 sm:mt-0">
                            @if (Str::endsWith($attachmentPath, ['.jpg', '.jpeg', '.png']))
                                <button type="button" x-on:click="$dispatch('open-photo-modal')"
                                        class="rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300">
                                    Lihat foto
                                </button>
                            @else
                                <a href="{{ route('private.files.show', ['path' => $attachmentPath]) }}" target="_blank" rel="noopener"
                                   class="rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300">
                                    Lihat PDF
                                </a>
                            @endif
                        </dd>
                    </div>
                @endif
                <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                    <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Diajukan</dt>
                    <dd class="mt-1 text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">{{ $dateTimeLabel($leave->created_at) }}</dd>
                </div>
                @if ($leave->status !== LeaveStatus::Pending)
                    <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Diputuskan</dt>
                        <dd class="mt-1 text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">
                            <div>{{ $dateTimeLabel($leave->decided_at) }}</div>
                            @if ($leave->approver)
                                <div class="mt-0.5 text-slate-600 dark:text-slate-400">oleh {{ $leave->approver->name }}</div>
                            @endif
                        </dd>
                    </div>
                    @if ($leave->status === LeaveStatus::Rejected && $leave->rejection_note)
                        <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                            <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Catatan Penolakan</dt>
                            <dd class="mt-1 whitespace-pre-line text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">{{ $leave->rejection_note }}</dd>
                        </div>
                    @endif
                @endif
            </dl>
        </section>

        {{-- Info pendukung --}}
        <section class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Info Pendukung</h2>
            </div>

            <dl class="divide-y divide-slate-100 dark:divide-slate-800">
                <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                    <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Total Hari Cuti {{ now()->year }}</dt>
                    <dd class="mt-1 text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">
                        <span class="font-semibold">{{ $totalDaysThisYear }}</span> hari kerja
                    </dd>
                </div>
                <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                    <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Pengajuan 3 Bulan Terakhir</dt>
                    <dd class="mt-1 text-sm sm:col-span-2 sm:mt-0">
                        @if ($recentLeaves->isEmpty())
                            <p class="text-slate-500 dark:text-slate-400">Tidak ada pengajuan lain</p>
                        @else
                            <div class="space-y-2">
                                @foreach ($recentLeaves as $recent)
                                    <div class="flex items-baseline gap-2">
                                        <span class="font-semibold {{ $recent->type->textClass() }}">{{ $recent->type->label() }}</span>
                                        <span class="text-slate-600 dark:text-slate-400">•</span>
                                        <span class="text-slate-900 dark:text-slate-100">{{ $dateLabel($recent->start_date) }}</span>
                                        @if ($recent->start_date->toDateString() !== $recent->end_date->toDateString())
                                            <span class="text-slate-600 dark:text-slate-400">–</span>
                                            <span class="text-slate-900 dark:text-slate-100">{{ $dateLabel($recent->end_date) }}</span>
                                        @endif
                                        <span class="text-slate-600 dark:text-slate-400">•</span>
                                        <span class="font-semibold {{ $recent->status->textClass() }}">{{ $recent->status->label() }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </dd>
                </div>
            </dl>
        </section>
    </x-page-overlap>

    {{-- Modal Setujui --}}
    @if ($canDecide)
        <div x-data="{ open: false }" x-on:open-approve-modal.window="open = true" x-on:close.stop="open = false" x-on:keydown.escape.window="open = false"
             x-show="open" class="fixed inset-0 z-50 overflow-y-auto" style="display: none;">
            <div class="flex min-h-screen items-end justify-center px-4 pb-20 pt-4 text-center sm:block sm:p-0">
                <div x-show="open" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                     x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                     x-on:click="open = false" class="fixed inset-0 bg-slate-500/75 transition-opacity dark:bg-slate-900/75"></div>

                <span class="hidden sm:inline-block sm:h-screen sm:align-middle">&#8203;</span>

                <div x-show="open" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-200"
                     x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                     class="inline-block transform overflow-hidden rounded-lg bg-white text-left align-bottom shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg sm:align-middle dark:bg-slate-900">
                    <form method="POST" action="{{ route('asm.pengajuan-sales.approve', [$leave, 'from' => request()->query('from')]) }}">
                        @csrf
                        <div class="bg-white px-4 pb-4 pt-5 sm:p-6 sm:pb-4 dark:bg-slate-900">
                            <div class="sm:flex sm:items-start">
                                <div class="mx-auto flex size-12 shrink-0 items-center justify-center rounded-full bg-emerald-100 sm:mx-0 sm:size-10 dark:bg-emerald-900/20">
                                    <x-icon name="check-badge" class="size-6 text-emerald-600 dark:text-emerald-400" />
                                </div>
                                <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left">
                                    <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Setujui Pengajuan</h3>
                                    <div class="mt-2">
                                        <p class="text-sm text-slate-500 dark:text-slate-400">
                                            Pengajuan <span class="font-semibold">{{ $leave->type->label() }}</span> dari <span class="font-semibold">{{ $leave->user?->name }}</span> akan disetujui.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="bg-slate-50 px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6 dark:bg-slate-800">
                            <button type="submit" class="inline-flex w-full justify-center rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:ml-3 sm:w-auto dark:bg-emerald-600 dark:hover:bg-emerald-700">
                                Setujui
                            </button>
                            <button type="button" x-on:click="open = false" class="mt-3 inline-flex w-full justify-center rounded-lg bg-white px-3 py-2 text-sm font-semibold text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-500 sm:mt-0 sm:w-auto dark:bg-slate-900 dark:text-slate-100 dark:ring-slate-700 dark:hover:bg-slate-800">
                                Batal
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Modal Tolak --}}
        <div x-data="{ open: false }" x-on:open-reject-modal.window="open = true" x-on:close.stop="open = false" x-on:keydown.escape.window="open = false"
             x-show="open" class="fixed inset-0 z-50 overflow-y-auto" style="display: none;">
            <div class="flex min-h-screen items-end justify-center px-4 pb-20 pt-4 text-center sm:block sm:p-0">
                <div x-show="open" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                     x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                     x-on:click="open = false" class="fixed inset-0 bg-slate-500/75 transition-opacity dark:bg-slate-900/75"></div>

                <span class="hidden sm:inline-block sm:h-screen sm:align-middle">&#8203;</span>

                <div x-show="open" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-200"
                     x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                     class="inline-block transform overflow-hidden rounded-lg bg-white text-left align-bottom shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg sm:align-middle dark:bg-slate-900">
                    <form method="POST" action="{{ route('asm.pengajuan-sales.reject', [$leave, 'from' => request()->query('from')]) }}" x-data="{ note: '' }">
                        @csrf
                        <div class="bg-white px-4 pb-4 pt-5 sm:p-6 sm:pb-4 dark:bg-slate-900">
                            <div class="sm:flex sm:items-start">
                                <div class="mx-auto flex size-12 shrink-0 items-center justify-center rounded-full bg-red-100 sm:mx-0 sm:size-10 dark:bg-red-900/20">
                                    <x-icon name="x-mark" class="size-6 text-red-600 dark:text-red-400" />
                                </div>
                                <div class="mt-3 w-full text-center sm:ml-4 sm:mt-0 sm:text-left">
                                    <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Tolak Pengajuan</h3>
                                    <div class="mt-2">
                                        <p class="text-sm text-slate-500 dark:text-slate-400">
                                            Berikan catatan penolakan untuk <span class="font-semibold">{{ $leave->user?->name }}</span>.
                                        </p>
                                    </div>
                                    <div class="mt-4">
                                        <label for="note" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Catatan <span class="text-red-600">*</span></label>
                                        <textarea id="note" name="note" rows="4" x-model="note" required maxlength="500"
                                                  class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-red-500 focus:ring-red-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('note') border-red-500 @enderror"
                                                  placeholder="Alasan penolakan..."></textarea>
                                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                            <span x-text="note.length"></span>/500 karakter
                                        </p>
                                        @error('note')
                                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="bg-slate-50 px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6 dark:bg-slate-800">
                            <button type="submit" class="inline-flex w-full justify-center rounded-lg bg-red-700 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 sm:ml-3 sm:w-auto dark:bg-red-600 dark:hover:bg-red-700">
                                Tolak
                            </button>
                            <button type="button" x-on:click="open = false" class="mt-3 inline-flex w-full justify-center rounded-lg bg-white px-3 py-2 text-sm font-semibold text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-500 sm:mt-0 sm:w-auto dark:bg-slate-900 dark:text-slate-100 dark:ring-slate-700 dark:hover:bg-slate-800">
                                Batal
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal Foto --}}
    @if ($attachmentPath && Str::endsWith($attachmentPath, ['.jpg', '.jpeg', '.png']))
        <div x-data="{ open: false }" x-on:open-photo-modal.window="open = true" x-on:close.stop="open = false" x-on:keydown.escape.window="open = false"
             x-show="open" class="fixed inset-0 z-50 overflow-y-auto" style="display: none;">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div x-show="open" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                     x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                     x-on:click="open = false" class="fixed inset-0 bg-slate-900/75 transition-opacity"></div>

                <div x-show="open" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 scale-95"
                     x-transition:enter-end="opacity-100 scale-100" x-transition:leave="ease-in duration-200"
                     x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
                     class="relative z-10 max-w-4xl">
                    <button type="button" x-on:click="open = false" class="absolute -right-2 -top-2 rounded-full bg-white p-2 shadow-lg hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:bg-slate-800 dark:hover:bg-slate-700">
                        <x-icon name="x-mark" class="size-5 text-slate-600 dark:text-slate-400" />
                    </button>
                    <img src="{{ route('private.files.show', ['path' => $attachmentPath]) }}" alt="Lampiran" class="max-h-[90vh] rounded-lg shadow-2xl">
                </div>
            </div>
        </div>
    @endif
</x-asm-layout>
