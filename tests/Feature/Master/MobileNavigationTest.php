<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\Outlet;
use App\Models\User;
use App\Services\ApprovalInboxService;
use App\Services\MessageService;
use App\Support\MasterMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Bottom navigation & sheet "Lainnya" (mobile) dan sumber menu bersama App\Support\MasterMenu.
 */
class MobileNavigationTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create(['name' => 'Master Utama', 'username' => 'master.utama']);
    }

    private function html(string $url): string
    {
        return $this->actingAs($this->master)->get($url)->assertOk()->getContent();
    }

    /** Potongan HTML antara penanda pembuka elemen dan penutupnya (cukup untuk elemen unik). */
    private function section(string $html, string $openPattern, string $close): string
    {
        $this->assertMatchesRegularExpression($openPattern, $html);
        preg_match($openPattern, $html, $m, PREG_OFFSET_CAPTURE);
        $start = $m[0][1];

        return substr($html, $start, strpos($html, $close, $start) - $start);
    }

    private function bottomNav(string $html): string
    {
        return $this->section($html, '~<nav aria-label="Navigasi utama"~', '</nav>');
    }

    private function sheet(string $html): string
    {
        return $this->section($html, '~<div id="master-more-sheet"~', 'data-testid="sheet-logout"');
    }

    // ---------------------------------------------------------------------
    // Sumber menu
    // ---------------------------------------------------------------------

    public function test_menu_source_bottom_and_sheet_items(): void
    {
        $this->assertSame(['Beranda', 'Approval', 'Outlet', 'Pesan'], array_column(MasterMenu::bottomItems(), 'label'));
        $this->assertSame(['home', 'check-badge', 'building-storefront', 'chat-bubble-left-right'], array_column(MasterMenu::bottomItems(), 'icon'));

        $sheet = collect(MasterMenu::sheetGroups())->mapWithKeys(fn ($g) => [$g['label'] => array_column($g['items'], 'label')])->all();
        $this->assertSame([
            'Pengguna & Wilayah' => ['Pengguna', 'Absensi Pengguna', 'Area', 'Tagging Map'],
            'Penugasan' => ['Rotasi Area ASM', 'Daily Task per Area'],
            'Produk' => ['Produk', 'Laporan Logistik'],
            'Laporan' => ['Export Laporan'],
        ], $sheet);

        // Sidebar tetap memakai label & ikon sendiri.
        $first = MasterMenu::groups()[0]['items'];
        $this->assertSame(['Dashboard', 'Approval'], array_column($first, 'label'));
        $this->assertSame('squares-2x2', $first[0]['icon']);
    }

    public function test_export_report_joins_sheet_once_route_exists(): void
    {
        Route::middleware(['web', 'auth'])->get('/master/reports', fn () => 'ok')->name('master.reports.index');
        app('router')->getRoutes()->refreshNameLookups();

        $this->assertSame(['Export Laporan'], array_column(collect(MasterMenu::sheetGroups())->firstWhere('label', 'Laporan')['items'], 'label'));
        $this->assertStringContainsString('Export Laporan', $this->sheet($this->html(route('master.dashboard'))));
    }

    // ---------------------------------------------------------------------
    // Bottom nav
    // ---------------------------------------------------------------------

    public function test_bottom_nav_items_and_active_state(): void
    {
        $nav = $this->bottomNav($this->html(route('master.dashboard')));

        $this->assertStringContainsString('lg:hidden', $nav);
        $this->assertStringContainsString('max-w-[480px]', $nav);
        foreach (['master.dashboard', 'master.approvals.index', 'master.outlets.index', 'master.messages.index'] as $route) {
            $this->assertStringContainsString('href="'.route($route).'"', $nav);
        }
        $this->assertSame(['Beranda', 'Approval', 'Outlet', 'Pesan', 'Lainnya'],
            array_map('trim', (preg_match_all('~text-\[11px\] leading-4">([^<]+)<~', $nav, $m) ? $m[1] : [])));
        $this->assertSame(1, substr_count($nav, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('~href="'.preg_quote(route('master.dashboard'), '~').'"[^>]*aria-current="page"~', $nav);

        // Halaman turunan Outlet tetap menandai Outlet.
        $outlet = Outlet::factory()->create(['area_id' => Area::factory()->create()->id]);
        $nav = $this->bottomNav($this->html(route('master.outlets.edit', $outlet)));
        $this->assertMatchesRegularExpression('~href="'.preg_quote(route('master.outlets.index'), '~').'"[^>]*aria-current="page"~', $nav);
    }

    public function test_more_is_active_on_sheet_pages(): void
    {
        $idle = 'font-medium text-slate-500';
        $active = 'bg-blue-50 font-semibold text-blue-800';

        $more = fn (string $url) => $this->section($this->bottomNav($this->html($url)), '~data-testid="bottom-more"~', '</button>');

        $this->assertStringContainsString($idle, $more(route('master.dashboard')));
        foreach (['master.users.index', 'master.daily-tasks.index', 'master.products.index', 'master.profile.edit'] as $route) {
            $html = $this->html(route($route));
            $this->assertStringContainsString($active, $more(route($route)), $route);
            $this->assertSame(0, substr_count($this->bottomNav($html), 'aria-current="page"'), $route);
        }
    }

    public function test_counts_badges_and_labels(): void
    {
        Cache::put(ApprovalInboxService::MENU_CACHE_KEY, 120);
        $asm = User::factory()->asm()->create();
        $service = app(MessageService::class);
        $thread = $service->startThread($this->master, $asm, 'Halo', 'lainnya', 'Isi');
        $this->travel(1)->minutes();
        $service->reply($thread, $asm, 'Balasan');

        $nav = $this->bottomNav($this->html(route('master.dashboard')));

        $this->assertStringContainsString('aria-label="Approval, 120 menunggu"', $nav);
        $this->assertStringContainsString('aria-label="Pesan, 1 belum dibaca"', $nav);
        $this->assertMatchesRegularExpression('~data-testid="bottom-count-approvals">99\+<~', $nav);
        $this->assertMatchesRegularExpression('~data-testid="bottom-count-messages">1<~', $nav);
        $this->assertStringContainsString('x-text="short(counts.messages)"', $nav);
    }

    public function test_zero_counts_are_hidden(): void
    {
        $nav = $this->bottomNav($this->html(route('master.dashboard')));

        $this->assertStringContainsString('aria-label="Approval"', $nav);
        $this->assertMatchesRegularExpression('~style="display: none"[^>]*data-testid="bottom-count-approvals"~', $nav);
        $this->assertMatchesRegularExpression('~style="display: none"[^>]*data-testid="bottom-count-messages"~', $nav);
    }

    // ---------------------------------------------------------------------
    // Sheet "Lainnya"
    // ---------------------------------------------------------------------

    public function test_sheet_groups_profile_and_logout(): void
    {
        $sheet = $this->sheet($this->html(route('master.users.index')));

        $this->assertStringContainsString('role="dialog"', $sheet);
        $this->assertStringContainsString('aria-modal="true"', $sheet);
        $this->assertStringContainsString('Menu lainnya', $sheet);
        $this->assertStringContainsString('max-h-[85vh]', $sheet);
        $this->assertSeeInOrderString(['Pengguna &amp; Wilayah', 'Pengguna', 'Absensi Pengguna', 'Area', 'Tagging Map', 'Penugasan', 'Rotasi Area ASM', 'Daily Task per Area', 'Produk', 'Laporan Logistik', 'Export Laporan', 'Profil Saya'], $sheet);
        $this->assertStringNotContainsString('>Outlet<', $sheet);
        $this->assertStringContainsString('Master Utama · @master.utama', $sheet);
        $this->assertMatchesRegularExpression('~href="'.preg_quote(route('master.users.index'), '~').'"[^>]*aria-current="page"~', $sheet);

        // Keluar di sheet: tutup sheet lalu buka konfirmasi (bukan langsung logout).
        $this->assertStringContainsString("closeSheet(false); \$dispatch('open-logout-modal'", $sheet);
        $this->assertStringNotContainsString('action="'.route('logout').'"', $sheet);
    }

    // ---------------------------------------------------------------------
    // Layout mobile
    // ---------------------------------------------------------------------

    public function test_mobile_layout_hides_drawer_and_hamburger(): void
    {
        $html = $this->html(route('master.dashboard'));

        // Sidebar & hamburger hanya di desktop; drawer mobile sudah tidak ada.
        $this->assertMatchesRegularExpression('~<aside id="master-sidebar"[^>]*class="[^"]*\bhidden\b[^"]*\blg:flex\b~s', $html);
        $this->assertMatchesRegularExpression('~x-ref="menuButton"[^>]*class="[^"]*\bhidden\b[^"]*\blg:inline-flex\b~s', $html);
        $this->assertStringNotContainsString('closeMenu()', $html);

        // Ruang bawah konten & tombol ke atas di atas bottom nav.
        $this->assertStringContainsString('pb-[calc(8.5rem+env(safe-area-inset-bottom))]', $html);
        $this->assertStringContainsString('bottom-[calc(5.5rem+env(safe-area-inset-bottom))]', $html);
        // Bottom nav disembunyikan saat mengetik; z-index di bawah sheet & dialog.
        $this->assertStringContainsString('x-show="! typing"', $html);
        $this->assertStringContainsString('viewport-fit=cover', $html);
    }

    private function assertSeeInOrderString(array $needles, string $haystack): void
    {
        $offset = 0;
        foreach ($needles as $needle) {
            $pos = strpos($haystack, $needle, $offset);
            $this->assertNotFalse($pos, "Tidak ditemukan berurutan: {$needle}");
            $offset = $pos + strlen($needle);
        }
    }
}
