<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * Menu satu panel (master, asm, ...) dari config/menus/{panel}.php. Dipakai sidebar desktop,
 * bottom navigation mobile, dan sheet "Lainnya" (layouts/panel.blade.php).
 *
 * Item:
 *   key, label, icon, route, active (pola nama route untuk penanda aktif, termasuk halaman turunan,
 *   mis. master.outlets.* menandai Outlet juga di master/outlets/5/edit),
 *   count (kunci angka badge, mis. 'approvals' | 'messages'), countLabel,
 *   poll (nama route JSON {count} untuk memperbarui angka, opsional),
 *   bottom (tampil di bottom nav: ['order' => n, 'label' => ..., 'icon' => ...] — label/ikon opsional),
 *   sidebar (false = tidak tampil di sidebar; mis. Profil Saya ASM yang hanya ada di sheet "Lainnya").
 * Grup: label (null = tanpa judul), sheet (true = isi sheet "Lainnya" di mobile).
 *
 * Item yang route-nya belum terdaftar disembunyikan (tidak ada link "#"), grup kosong dibuang.
 */
final class PanelMenu
{
    /** @param  list<array{label: ?string, sheet: bool, items: list<array<string, mixed>>}>  $definition */
    public function __construct(private readonly array $definition) {}

    public static function for(string $panel): self
    {
        return new self((array) config("menus.{$panel}.groups", []));
    }

    /** @return list<array{label: ?string, sheet: bool, items: list<array<string, mixed>>}> */
    public function definition(): array
    {
        return $this->definition;
    }

    /**
     * Grup sidebar: hanya item dengan route terdaftar, tanpa grup kosong.
     *
     * @return list<array{label: ?string, sheet: bool, items: list<array<string, mixed>>}>
     */
    public function groups(): array
    {
        return collect($this->definition)
            ->map(fn (array $group) => ['items' => array_values(array_filter(
                $group['items'],
                fn (array $item) => ($item['sidebar'] ?? true) && self::available($item),
            )), ...array_diff_key($group, ['items' => 1])])
            ->filter(fn (array $group) => $group['items'] !== [])
            ->values()
            ->all();
    }

    /**
     * Item bottom nav (selain "Lainnya"), urut 'order'; label & ikon bottom menimpa yang sidebar.
     *
     * @return list<array<string, mixed>>
     */
    public function bottomItems(): array
    {
        return collect($this->groups())
            ->flatMap(fn (array $group) => $group['items'])
            ->filter(fn (array $item) => isset($item['bottom']))
            ->sortBy(fn (array $item) => $item['bottom']['order'])
            ->map(fn (array $item) => array_merge($item, array_intersect_key($item['bottom'], ['label' => 1, 'icon' => 1])))
            ->values()
            ->all();
    }

    /**
     * Isi sheet "Lainnya": grup bertanda sheet, tanpa item yang sudah ada di bottom nav.
     *
     * @return list<array{label: ?string, sheet: bool, items: list<array<string, mixed>>}>
     */
    public function sheetGroups(): array
    {
        return collect($this->groups())
            ->filter(fn (array $group) => $group['sheet'])
            ->map(fn (array $group) => ['items' => array_values(array_filter($group['items'], fn (array $item) => ! isset($item['bottom']))), ...array_diff_key($group, ['items' => 1])])
            ->filter(fn (array $group) => $group['items'] !== [])
            ->values()
            ->all();
    }

    /** Item profil (baris bawah sheet), termasuk yang disembunyikan dari sidebar. */
    public function profileItem(): ?array
    {
        return collect($this->definition)
            ->flatMap(fn (array $group) => $group['items'])
            ->first(fn (array $item) => ($item['key'] ?? null) === 'profile' && self::available($item));
    }

    /** "Lainnya" aktif bila halaman sekarang salah satu menu di sheet (termasuk Profil Saya). */
    public function sheetActive(): bool
    {
        $items = collect($this->sheetGroups())->flatMap(fn (array $group) => $group['items']);
        if ($profile = $this->profileItem()) {
            $items->push($profile);
        }

        return $items->contains(fn (array $item) => self::isActive($item));
    }

    /** Semua nama ikon yang dipakai menu (termasuk item yang belum tampil). */
    public function iconNames(): array
    {
        return collect($this->definition)
            ->flatMap(fn (array $group) => $group['items'])
            ->flatMap(fn (array $item) => array_filter([$item['icon'] ?? null, $item['bottom']['icon'] ?? null]))
            ->unique()
            ->values()
            ->all();
    }

    public static function isActive(array $item): bool
    {
        return request()->routeIs($item['active'] ?? $item['route']);
    }

    /** "99+" bila lebih dari 99. */
    public static function shortCount(int $count): string
    {
        return $count > 99 ? '99+' : (string) $count;
    }

    public static function available(array $item): bool
    {
        return filled($item['route'] ?? null) && Route::has($item['route']);
    }
}
