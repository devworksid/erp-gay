<?php

namespace App\Support;

/**
 * Menu panel MASTER: pembungkus statis PanelMenu::for('master') (definisi di config/menus/master.php).
 * Dipertahankan supaya kode & test yang memanggil MasterMenu::... tetap berjalan.
 */
final class MasterMenu
{
    public static function menu(): PanelMenu
    {
        return PanelMenu::for('master');
    }

    /** @return list<array{label: ?string, sheet: bool, items: list<array<string, mixed>>}> */
    public static function definition(): array
    {
        return self::menu()->definition();
    }

    public static function groups(): array
    {
        return self::menu()->groups();
    }

    public static function bottomItems(): array
    {
        return self::menu()->bottomItems();
    }

    public static function sheetGroups(): array
    {
        return self::menu()->sheetGroups();
    }

    public static function profileItem(): ?array
    {
        return self::menu()->profileItem();
    }

    public static function sheetActive(): bool
    {
        return self::menu()->sheetActive();
    }

    public static function isActive(array $item): bool
    {
        return PanelMenu::isActive($item);
    }

    public static function shortCount(int $count): string
    {
        return PanelMenu::shortCount($count);
    }

    public static function available(array $item): bool
    {
        return PanelMenu::available($item);
    }
}
