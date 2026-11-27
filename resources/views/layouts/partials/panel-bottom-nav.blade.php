{{--
    Bottom navigation mobile (di bawah lg), bentuk pill melayang. Desktop tidak terpengaruh (lg:hidden).
    - Item dari $menu->bottomItems() (App\Support\PanelMenu) + tombol "Lainnya" (sheet, lihat panel-more-sheet).
    - Jumlah kolom menyesuaikan item yang route-nya ada (minimal Beranda + Lainnya).
    - Angka dari state bersama "counts" di <body> (sama dengan sidebar; Message Box dipolling).
    - Disembunyikan saat keyboard HP terbuka ("typing") supaya tidak menutupi form.
    - z-30: di atas konten, top bar (z-20) & tombol "Kembali ke atas" (z-25); di bawah sheet (z-40) & dialog (z-50).
    Butuh: $menu (PanelMenu), $menuCounts (['approvals' => int, 'messages' => int, ...]; kunci tak ada = 0).
--}}
@php
    use App\Support\PanelMenu;

    $bottomItems = $menu->bottomItems();
    $sheetActive = $menu->sheetActive();
    // Titik hijau di "Lainnya" bila salah satu item sheet punya penanda aktif (mis. kunjungan berjalan).
    $sheetDot = collect($menu->sheetGroups())->flatMap(fn ($g) => $g['items'])
        ->contains(fn ($item) => isset($item['dot']) && (($menuDots ?? [])[$item['dot']] ?? false));
    // Kolom = item + "Lainnya" (kelas ditulis lengkap supaya terbaca Tailwind).
    $gridCols = [1 => 'grid-cols-1', 2 => 'grid-cols-2', 3 => 'grid-cols-3', 4 => 'grid-cols-4', 5 => 'grid-cols-5', 6 => 'grid-cols-6'][min(6, count($bottomItems) + 1)];

    $itemLink = 'flex h-full min-h-[48px] min-w-0 items-center justify-center rounded-full focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:focus-visible:ring-blue-500';
    // 5 kolom (4 item + Lainnya) di 360px: kolom ±64px, jadi padding pill dikecilkan supaya label 1 baris muat.
    $pill = 'flex min-w-[48px] max-w-full flex-col items-center gap-0.5 rounded-full py-1.5 transition-colors duration-150 motion-reduce:transition-none '
        .(count($bottomItems) >= 4 ? 'px-1.5' : 'px-2');
    $pillActive = 'bg-blue-50 font-semibold text-blue-800 dark:bg-blue-500/10 dark:text-blue-400';
    $pillIdle = 'font-medium text-slate-500 dark:text-slate-400';
    // Ikon 22px: selektor anak menimpa ukuran default x-icon (h-5 w-5).
    $iconBox = 'relative inline-flex [&>svg]:h-[22px] [&>svg]:w-[22px]';
    $badge = 'absolute -right-2.5 -top-1.5 inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold leading-none text-white ring-2 ring-white dark:ring-slate-900';
@endphp

<nav aria-label="Navigasi utama"
     x-show="! typing"
     x-transition:enter="transition duration-150 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-4 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
     x-transition:leave="transition duration-100 ease-in motion-reduce:transition-none" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-4 opacity-0"
     class="fixed inset-x-3 bottom-[calc(12px+env(safe-area-inset-bottom))] z-30 mx-auto max-w-[480px] lg:hidden"
     data-testid="bottom-nav">
    <ul class="grid h-16 {{ $gridCols }} items-center rounded-full border border-slate-200 bg-white px-1.5 shadow-md dark:border-slate-800 dark:bg-slate-900">
        @foreach ($bottomItems as $item)
            @php
                $active = PanelMenu::isActive($item);
                $countKey = $item['count'] ?? null;
                $count = $countKey ? ($menuCounts[$countKey] ?? 0) : 0;
                $countLabel = $item['countLabel'] ?? '';
                $label = $item['label'];
                $dot = isset($item['dot']) && (($menuDots ?? [])[$item['dot']] ?? false);
            @endphp
            <li class="h-full min-w-0">
                <a href="{{ route($item['route']) }}"
                   class="{{ $itemLink }}"
                   @if ($active) aria-current="page" @endif
                   aria-label="{{ $label }}{{ $count > 0 ? ', '.$count.' '.$countLabel : '' }}{{ $dot ? ', '.($item['dotLabel'] ?? 'aktif') : '' }}"
                   @if ($countKey)
                       x-bind:aria-label="@js($label) + (counts.{{ $countKey }} > 0 ? ', ' + counts.{{ $countKey }} + ' ' + @js($countLabel) : '')"
                   @endif>
                    <span @class([$pill, $pillActive => $active, $pillIdle => ! $active])>
                        <span class="{{ $iconBox }}">
                            <x-icon :name="$item['icon']" />
                            @if ($dot)
                                {{-- Titik hijau (mis. kunjungan berjalan), sama dengan sidebar. --}}
                                <span class="absolute -right-1 -top-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-white dark:bg-emerald-400 dark:ring-slate-900" aria-hidden="true" data-testid="bottom-dot-{{ $item['key'] }}"></span>
                            @endif
                            @if ($countKey)
                                <span x-show="counts.{{ $countKey }} > 0" x-text="short(counts.{{ $countKey }})"
                                      @if ($count === 0) style="display: none" @endif
                                      class="{{ $badge }}" aria-hidden="true" data-testid="bottom-count-{{ $item['key'] }}">{{ PanelMenu::shortCount($count) }}</span>
                            @endif
                        </span>
                        <span class="whitespace-nowrap text-[11px] leading-4">{{ $label }}</span>
                    </span>
                </a>
            </li>
        @endforeach

        {{-- Lainnya: membuka sheet; aktif bila halaman ini ada di sheet atau sheet sedang terbuka. --}}
        <li class="h-full min-w-0">
            <button type="button" x-ref="moreButton" x-on:click="sheet ? closeSheet() : openSheet()"
                    aria-haspopup="dialog" aria-controls="master-more-sheet" x-bind:aria-expanded="sheet.toString()" aria-expanded="false"
                    class="{{ $itemLink }} w-full" data-testid="bottom-more">
                {{-- Kelas awal dari server; Alpine menukar aktif <-> tidak aktif (sintaks objek menghapus yang false). --}}
                <span @class([$pill, $pillActive => $sheetActive, $pillIdle => ! $sheetActive])
                      x-bind:class="{ @js($pillActive): sheet || @js($sheetActive), @js($pillIdle): ! (sheet || @js($sheetActive)) }">
                    <span class="{{ $iconBox }}">
                        <x-icon name="squares-2x2" />
                        @if ($sheetDot)
                            <span class="absolute -right-1 -top-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-white dark:bg-emerald-400 dark:ring-slate-900" aria-hidden="true" data-testid="bottom-more-dot"></span>
                        @endif
                    </span>
                    <span class="whitespace-nowrap text-[11px] leading-4">Lainnya</span>
                </span>
            </button>
        </li>
    </ul>
</nav>
