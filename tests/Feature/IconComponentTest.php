<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IconComponentTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function icons(): array
    {
        return array_map(fn ($name) => [$name], array_combine($names = [
            'squares-2x2', 'users', 'user-circle', 'building-storefront', 'map', 'cube', 'arrow-left-on-rectangle', 'arrows-right-left', 'bars-3', 'chevron-up', 'map-pin', 'arrows-pointing-out', 'clipboard-document-list', 'chevron-left', 'chevron-right', 'archive-box', 'archive-box-arrow-down', 'calendar-days', 'check-badge', 'chat-bubble-left-right', 'arrow-down-tray', 'home',
            'clock', 'shopping-cart', 'chart-bar', 'banknotes', 'document-text', 'paper-airplane',
        ], $names));
    }

    #[DataProvider('icons')]
    public function test_icon_renders_outline_svg(string $name): void
    {
        $html = Blade::render('<x-icon :name="$name" />', ['name' => $name]);

        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('stroke="currentColor"', $html);
        $this->assertStringContainsString('stroke-width="1.5"', $html);
        $this->assertStringContainsString('viewBox="0 0 24 24"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('h-5 w-5', $html);
        $this->assertStringContainsString('<path', $html);
    }

    public function test_icon_accepts_extra_classes(): void
    {
        $html = Blade::render('<x-icon name="cube" class="text-red-700" />');

        $this->assertStringContainsString('h-5 w-5 shrink-0 text-red-700', $html);
    }

    public function test_unknown_icon_throws_a_clear_error(): void
    {
        $this->expectExceptionMessage('Ikon [tidak-ada] belum tersedia di komponen x-icon.');

        Blade::render('<x-icon name="tidak-ada" />');
    }
}
