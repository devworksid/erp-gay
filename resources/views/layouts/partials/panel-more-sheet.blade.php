{{--
    Bottom sheet "Lainnya" (mobile, di bawah lg). Isi dari $menu->sheetGroups() (App\Support\PanelMenu).
    - Dibuka/ditutup lewat state di <body>: sheet, openSheet(), closeSheet(), trapSheet(), onDrag*().
    - Tutup: tombol Tutup, klik overlay, Escape, memilih menu, atau geser ke bawah pada garis pegangan.
    - Keluar: menutup sheet lalu membuka konfirmasi <x-logout-modal> (form logout ada di modal).
    - Saat terbuka: scroll halaman dikunci (overflow-hidden di <html>), fokus dikunci di sheet,
      saat ditutup fokus kembali ke tombol "Lainnya" ($focusSafely, aman bila elemen tidak ada).
    - z-40 (overlay & panel): di atas bottom nav (z-30), di bawah dialog halaman (z-50).
--}}
@php
    use App\Support\PanelMenu;

    $sheetGroups = $menu->sheetGroups();
    $profile = $menu->profileItem();
    $user = auth()->user();

    $tile = 'flex min-h-[84px] flex-col items-center justify-center gap-1.5 rounded-xl px-2 py-3 text-center transition-colors duration-150 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 motion-reduce:transition-none dark:focus-visible:ring-blue-500';
    $tileActive = 'bg-blue-50 text-blue-800 dark:bg-blue-500/10 dark:text-blue-400';
    $tileIdle = 'text-slate-700 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800';
@endphp

<div x-cloak x-show="sheet" class="fixed inset-0 z-40 lg:hidden">
    {{-- Overlay --}}
    <div x-show="sheet" x-on:click="closeSheet()" aria-hidden="true"
         x-transition:enter="transition-opacity duration-200 motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity duration-150 motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-slate-900/50"></div>

    {{-- Panel --}}
    <div id="master-more-sheet" x-ref="sheet" x-show="sheet"
         role="dialog" aria-modal="true" aria-labelledby="master-more-sheet-title" tabindex="-1"
         x-on:keydown.tab="trapSheet($event)"
         x-bind:style="dragY > 0 ? `transform: translateY(${dragY}px); transition: none` : ''"
         x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
         x-transition:leave="transition duration-200 ease-in motion-reduce:transition-none" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
         class="absolute inset-x-0 bottom-0 flex max-h-[85vh] flex-col rounded-t-2xl bg-white pb-[env(safe-area-inset-bottom)] shadow-md focus:outline-none dark:bg-slate-900"
         data-testid="more-sheet">

        {{-- Garis pegangan + judul (area geser untuk menutup) --}}
        <div class="shrink-0 touch-none px-4 pt-2"
             x-on:touchstart.passive="onDragStart($event)"
             x-on:touchmove.passive="onDragMove($event)"
             x-on:touchend="onDragEnd()" x-on:touchcancel="onDragEnd()">
            <span class="mx-auto block h-1.5 w-10 rounded-full bg-slate-300 dark:bg-slate-600" aria-hidden="true"></span>
            <div class="flex items-center justify-between gap-3 py-2">
                <h2 id="master-more-sheet-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Menu lainnya</h2>
                <button type="button" x-on:click="closeSheet()"
                        class="inline-flex min-h-[44px] items-center rounded px-2 text-sm font-semibold text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:focus-visible:ring-blue-500">Tutup</button>
            </div>
        </div>

        {{-- Isi (scroll) --}}
        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 pb-4">
            @foreach ($sheetGroups as $group)
                <section @class(['mt-4' => ! $loop->first]) aria-labelledby="sheet-group-{{ $loop->index }}">
                    <h3 id="sheet-group-{{ $loop->index }}" class="mb-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400">{{ $group['label'] }}</h3>
                    <ul class="grid grid-cols-3 gap-2">
                        @foreach ($group['items'] as $item)
                            @php
                                $active = PanelMenu::isActive($item);
                                $dot = isset($item['dot']) && (($menuDots ?? [])[$item['dot']] ?? false);
                            @endphp
                            <li class="min-w-0">
                                <a href="{{ route($item['route']) }}" x-on:click="closeSheet(false)"
                                   @if ($active) aria-current="page" @endif
                                   @class([$tile, $tileActive => $active, $tileIdle => ! $active])>
                                    <span class="relative inline-flex [&>svg]:h-6 [&>svg]:w-6">
                                        <x-icon :name="$item['icon']" />
                                        @if ($dot)
                                            <span class="absolute -right-1 -top-1 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-white dark:bg-emerald-400 dark:ring-slate-900" data-testid="sheet-dot-{{ $item['key'] }}"></span>
                                        @endif
                                    </span>
                                    @if ($dot)
                                        <span class="sr-only">({{ $item['dotLabel'] ?? 'aktif' }})</span>
                                    @endif
                                    <span @class(['line-clamp-2 break-words text-xs leading-4', 'font-semibold' => $active, 'font-medium' => ! $active])>{{ $item['label'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>

        {{-- Profil & keluar --}}
        <div class="shrink-0 border-t border-slate-200 px-4 py-3 dark:border-slate-800">
            <div class="flex items-center justify-between gap-3">
                @if ($profile)
                    @php $onProfile = PanelMenu::isActive($profile); @endphp
                    <a href="{{ route($profile['route']) }}" x-on:click="closeSheet(false)"
                       @if ($onProfile) aria-current="page" @endif
                       @class([
                           'flex min-h-[48px] min-w-0 flex-1 items-center gap-3 rounded-xl px-2 py-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:focus-visible:ring-blue-500',
                           $tileActive => $onProfile,
                           'text-slate-700 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800' => ! $onProfile,
                       ])>
                        <span class="inline-flex shrink-0 [&>svg]:h-6 [&>svg]:w-6"><x-icon :name="$profile['icon']" /></span>
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold">{{ $profile['label'] }}</span>
                            <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ $user?->name }}{{ $user?->username ? ' · @'.$user->username : '' }}</span>
                        </span>
                    </a>
                @endif
                {{-- Tutup sheet dulu, lalu buka konfirmasi; fokus kembali ke tombol "Lainnya" bila dibatalkan. --}}
                <button type="button" aria-haspopup="dialog"
                        x-on:click="closeSheet(false); $dispatch('open-logout-modal', { trigger: $el, fallback: $refs.moreButton })"
                        class="inline-flex min-h-[48px] shrink-0 items-center rounded px-2 text-sm font-semibold text-red-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 dark:text-red-400 dark:focus-visible:ring-red-400"
                        data-testid="sheet-logout">Keluar</button>
            </div>
        </div>
    </div>
</div>
