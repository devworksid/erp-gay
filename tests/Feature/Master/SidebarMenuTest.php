<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Menu sidebar master: urutan & grup, tanpa Supplier/Diskon/link "#", penanda aktif termasuk
 * halaman turunan, dan menu yang route-nya belum ada disembunyikan.
 */
class SidebarMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create();
    }

    /** Isi <nav> sidebar saja (desktop, diciutkan, dan drawer memakai elemen yang sama). */
    private function nav(string $url): string
    {
        $html = $this->actingAs($this->master)->get($url)->assertOk()->getContent();
        preg_match('~<nav[^>]*aria-label="Navigasi master"[^>]*>(.*?)</nav>~s', $html, $m);
        $this->assertNotEmpty($m, 'Sidebar tidak ditemukan.');

        return $m[1];
    }

    /**
     * Item menu per <li>: label statis (aria-label tanpa prefix x-bind:) dan status aktif.
     *
     * @return list<array{label: string, active: bool}>
     */
    private function items(string $nav): array
    {
        $items = [];
        foreach (array_slice(explode('<li>', $nav), 1) as $li) {
            if (preg_match('~(?<![:\w-])aria-label="([^"(]+?)(?: \(\d|")~', $li, $m)) {
                $items[] = ['label' => trim($m[1]), 'active' => str_contains($li, 'aria-current="page"')];
            }
        }

        return $items;
    }

    public function test_menu_order_groups_and_no_dead_links(): void
    {
        $nav = $this->nav(route('master.dashboard'));

        // Label item & grup sesuai urutan.
        $this->assertSame([
            'Dashboard', 'Approval',
            'Pengguna', 'Absensi Pengguna', 'Area', 'Outlet', 'Tagging Map',
            'Rotasi Area ASM', 'Daily Task per Area',
            'Produk', 'Laporan Logistik',
            'Export Laporan',
            'Message Box',
            'Profil Saya',
        ], array_column($this->items($nav), 'label'));

        preg_match_all('~uppercase[^>]*>([^<]+)</p>~', $nav, $groups);
        $this->assertSame(['Pengguna &amp; Wilayah', 'Penugasan', 'Produk', 'Laporan', 'Komunikasi', 'Akun'], array_map('trim', $groups[1]));

        $this->assertStringNotContainsString('Supplier', $nav);
        $this->assertStringNotContainsString('Diskon', $nav);
        $this->assertStringNotContainsString('href="#"', $nav);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function activePages(): array
    {
        return [
            'outlet edit' => ['outlet-edit', 'Outlet'],
            'outlet create' => ['outlet-create', 'Outlet'],
            'user create' => ['user-create', 'Pengguna'],
            'messages create' => ['messages-create', 'Message Box'],
            'approvals' => ['approvals', 'Approval'],
            'attendances' => ['attendances', 'Absensi Pengguna'],
            'profile' => ['profile', 'Profil Saya'],
            'dashboard' => ['dashboard', 'Dashboard'],
        ];
    }

    #[DataProvider('activePages')]
    public function test_active_marker_includes_child_pages(string $page, string $label): void
    {
        $url = match ($page) {
            'outlet-edit' => route('master.outlets.edit', Outlet::factory()->create(['area_id' => Area::factory()->create()->id])),
            'outlet-create' => route('master.outlets.create'),
            'user-create' => route('master.users.create'),
            'messages-create' => route('master.messages.create'),
            'approvals' => route('master.approvals.index'),
            'attendances' => route('master.attendances.index'),
            'profile' => route('master.profile.edit'),
            'dashboard' => route('master.dashboard'),
        };

        $active = array_values(array_filter($this->items($this->nav($url)), fn ($i) => $i['active']));
        $this->assertSame([$label], array_column($active, 'label'));
    }

    public function test_export_menu_appears_once_route_exists(): void
    {
        Route::middleware(['web', 'auth'])->get('/master/reports', fn () => 'ok')->name('master.reports.index');
        app('router')->getRoutes()->refreshNameLookups();

        $nav = $this->nav(route('master.dashboard'));

        $this->assertStringContainsString('aria-label="Export Laporan"', $nav);
        $this->assertStringContainsString('href="'.route('master.reports.index').'"', $nav);
        $this->assertMatchesRegularExpression('~>\s*Laporan\s*</p>~', $nav);
    }
}
