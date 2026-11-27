<?php

namespace Tests\Feature\Master;

use App\Enums\LeaveStatus;
use App\Enums\ProductApprovalStatus;
use App\Models\ApprovalLog;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\LeaveRequest;
use App\Models\Product;
use App\Models\User;
use App\Services\ApprovalInboxService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Kotak masuk Approval (master). "Sekarang" = Jumat 20 Nov 2026 10:00 WIB.
 */
class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $master;

    private User $asm;

    private User $logistik;

    private Area $kota;

    private Area $sooko;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', self::TZ));

        $this->master = User::factory()->master()->create(['name' => 'Master Utama']);
        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);
        $this->asm = User::factory()->asm()->create(['name' => 'Asmara', 'area_id' => $this->kota->id]);
        $this->logistik = User::factory()->logistik()->create(['name' => 'Budi Gudang']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    // ---------------------------------------------------------------------
    // Data contoh
    // ---------------------------------------------------------------------

    private function pendingSales(string $name = 'Rina Kartika', ?Area $area = null, int $daysAgo = 2): User
    {
        $user = User::factory()->pending()->create([
            'name' => $name,
            'username' => 'sales.'.strtolower(strtok($name, ' ')),
            'area_id' => ($area ?? $this->kota)->id,
            'asm_id' => $this->asm->id,
            'created_by' => $this->asm->id,
            // NIK unik per nama (nik_hash unik); berakhiran 0001 untuk akun pertama.
            'nik' => $name === 'Rina Kartika' ? '3516014403950001' : fake()->unique()->numerify('3516############'),
        ]);
        $user->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

        return $user;
    }

    private function pendingSku(string $name = 'Kopi Susu 30 g', int $daysAgo = 3): Product
    {
        return Product::factory()->pending()->create([
            'name' => $name, 'selling_price' => 2500, 'created_by' => $this->logistik->id, 'created_at' => now()->subDays($daysAgo),
        ]);
    }

    private function asmLeave(?User $asm = null, int $daysAgo = 1, string $type = 'sakit'): LeaveRequest
    {
        return LeaveRequest::factory()->for($asm ?? $this->asm)->type($type)->between('2026-11-12', '2026-11-13')
            ->create(['reason' => 'Demam tinggi.', 'created_at' => now()->subDays($daysAgo)]);
    }

    private function index(array $query = [])
    {
        return $this->actingAs($this->master)->get(route('master.approvals.index', $query))->assertOk();
    }

    /** @return list<string> "type:id" sesuai urutan tampil */
    private function keys(array $query = []): array
    {
        return collect($this->index($query)->viewData('items')->items())->map(fn ($i) => $i->type.':'.$i->id)->all();
    }

    private function approve(string $type, int $id)
    {
        return $this->actingAs($this->master)->post(route('master.approvals.approve', [$type, $id]));
    }

    private function reject(string $type, int $id, ?string $note = 'Data belum lengkap, mohon revisi.')
    {
        return $this->actingAs($this->master)
            ->from(route('master.approvals.show', [$type, $id]))
            ->post(route('master.approvals.reject', [$type, $id]), $note === null ? [] : ['note' => $note]);
    }

    // ---------------------------------------------------------------------
    // Akses
    // ---------------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function otherRoles(): array
    {
        return ['asm' => ['asm'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_are_forbidden(string $role): void
    {
        $user = User::factory()->state(['role' => $role, 'asm_id' => null])->create();
        $sku = $this->pendingSku();

        $this->actingAs($user)->get(route('master.approvals.index'))->assertForbidden();
        $this->actingAs($user)->get(route('master.approvals.show', ['product_sku', $sku->id]))->assertForbidden();
        $this->actingAs($user)->post(route('master.approvals.approve', ['product_sku', $sku->id]))->assertForbidden();
        $this->assertSame(ProductApprovalStatus::Pending, $sku->fresh()->approval_status);
    }

    public function test_unknown_type_is_404(): void
    {
        $sku = $this->pendingSku();

        $this->actingAs($this->master)->get(route('master.approvals.show', ['tidak_ada', $sku->id]))->assertNotFound();
        $this->actingAs($this->master)->post(route('master.approvals.approve', ['tidak_ada', $sku->id]))->assertNotFound();
        $this->actingAs($this->master)->post(route('master.approvals.reject', ['tidak_ada', $sku->id]))->assertNotFound();
        $this->actingAs($this->master)->get(route('master.approvals.show', ['product_sku', 999]))->assertNotFound();
        // Sales yang sudah ada tapi bukan sales -> bukan subjek jenis ini.
        $this->actingAs($this->master)->get(route('master.approvals.show', ['sales_account', $this->asm->id]))->assertNotFound();
    }

    // ---------------------------------------------------------------------
    // Daftar & filter
    // ---------------------------------------------------------------------

    public function test_index_merges_three_types_oldest_first(): void
    {
        $sales = $this->pendingSales(daysAgo: 2);
        $sku = $this->pendingSku(daysAgo: 3);
        $leave = $this->asmLeave(daysAgo: 1);

        $this->assertSame(["product_sku:{$sku->id}", "sales_account:{$sales->id}", "asm_leave:{$leave->id}"], $this->keys());

        $this->index()
            ->assertSee('Tinjau pengajuan dari ASM dan Logistik.')
            ->assertSee('Kopi Susu 30 g · Rp2.500')
            ->assertSee('Rina Kartika · @sales.rina · Kota Mojokerto')
            ->assertSee('Sakit · 12–13 Nov 2026')
            ->assertSee('SKU baru (1)')
            ->assertSee('Sales baru (1)')
            ->assertSee('Cuti/izin ASM (1)')
            ->assertSee('Pengajuan paling lama 3 hari')
            ->assertSee('Menampilkan 3 dari 3 pengajuan')
            ->assertSee(route('master.approvals.show', ['product_sku', $sku->id]));
    }

    public function test_type_status_area_and_search_filters(): void
    {
        $kotaSales = $this->pendingSales('Rina Kartika', $this->kota);
        $sookoSales = $this->pendingSales('Fajar Hidayat', $this->sooko, 1);
        $sku = $this->pendingSku();
        $leave = $this->asmLeave();
        $done = $this->pendingSku('Teh Melati', 5);
        $this->approve('product_sku', $done->id);
        $rejected = $this->pendingSku('Gula Aren', 6);
        $this->reject('product_sku', $rejected->id);

        $this->assertSame(["sales_account:{$kotaSales->id}", "sales_account:{$sookoSales->id}"], $this->keys(['jenis' => 'sales_account']));
        $this->assertSame(["product_sku:{$sku->id}"], $this->keys(['jenis' => 'product_sku']));

        // Status.
        $this->assertSame(["product_sku:{$done->id}"], $this->keys(['status' => 'disetujui']));
        $this->assertSame(["product_sku:{$rejected->id}"], $this->keys(['status' => 'ditolak']));
        // Semua: menunggu (terlama dulu) lalu riwayat (terbaru dulu).
        $all = $this->keys(['status' => 'semua']);
        $this->assertCount(6, $all);
        $this->assertSame(["product_sku:{$rejected->id}", "product_sku:{$done->id}"], array_slice($all, 4));

        // Area: SKU tidak terikat area -> tidak ikut; ASM area Kota ikut.
        $this->assertSame(["sales_account:{$kotaSales->id}", "asm_leave:{$leave->id}"], $this->keys(['area' => $this->kota->id]));
        $this->assertSame(["sales_account:{$sookoSales->id}"], $this->keys(['area' => $this->sooko->id]));

        // Cari: nama pengaju atau ringkasan.
        $this->assertSame(["sales_account:{$sookoSales->id}"], $this->keys(['q' => 'fajar']));
        $this->assertSame(["product_sku:{$sku->id}"], $this->keys(['q' => 'kopi']));
        $this->assertSame(["product_sku:{$sku->id}"], $this->keys(['q' => 'Budi Gudang']));

        // Nilai tidak valid -> default.
        $this->assertCount(4, $this->keys(['status' => 'x', 'jenis' => 'x', 'area' => 999]));

        $this->index(['q' => 'fajar'])->assertSee('Menampilkan 1 dari 4 pengajuan')->assertSee('Hapus filter');
    }

    public function test_asm_with_rotation_area_matches_area_filter(): void
    {
        $asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $asm->id, 'area_id' => $this->sooko->id, 'start_date' => '2026-11-01']);
        $leave = $this->asmLeave($asm);

        $this->assertSame(["asm_leave:{$leave->id}"], $this->keys(['area' => $this->sooko->id]));
        $this->assertSame('Sooko', $this->index()->viewData('items')->first()->area);
    }

    public function test_sales_leave_requests_are_not_listed(): void
    {
        $sales = User::factory()->create(['area_id' => $this->kota->id]);
        $salesLeave = LeaveRequest::factory()->for($sales)->type('sakit')->create();

        $this->assertSame([], $this->keys());
        $this->index()->assertSee('Tidak ada pengajuan yang menunggu.');
        $this->actingAs($this->master)->get(route('master.approvals.show', ['asm_leave', $salesLeave->id]))->assertNotFound();
        $this->approve('asm_leave', $salesLeave->id)->assertNotFound();
        $this->assertSame(LeaveStatus::Pending, $salesLeave->fresh()->status);
    }

    public function test_empty_states(): void
    {
        $this->index()->assertSee('Tidak ada pengajuan yang menunggu.');
        $this->index(['jenis' => 'product_sku', 'status' => 'ditolak'])->assertSee('Tidak ada pengajuan yang cocok dengan filter.');
    }

    public function test_pagination(): void
    {
        Product::factory()->count(23)->pending()->create(['created_by' => $this->logistik->id]);

        $page1 = $this->index()->viewData('items');
        $this->assertSame(20, $page1->count());
        $this->assertSame(23, $page1->total());
        $this->assertCount(3, $this->index(['page' => 2])->viewData('items')->items());
    }

    // ---------------------------------------------------------------------
    // Tinjau
    // ---------------------------------------------------------------------

    public function test_show_pages_for_each_type(): void
    {
        $sales = $this->pendingSales();
        $sku = $this->pendingSku();
        $leave = $this->asmLeave();

        $this->actingAs($this->master)->get(route('master.approvals.show', ['sales_account', $sales->id]))->assertOk()
            ->assertSee('Sales baru')
            ->assertSee('Diajukan oleh Asmara (ASM)')
            ->assertSee('3516••••••••0001')
            ->assertDontSee('3516014403950001')
            ->assertSee('Kepegawaian')
            ->assertSee('Setujui')
            ->assertSee('Tolak')
            ->assertSee('Belum ada keputusan untuk pengajuan ini.');

        $this->actingAs($this->master)->get(route('master.approvals.show', ['product_sku', $sku->id]))->assertOk()
            ->assertSee('SKU baru')
            ->assertSee($sku->sku)
            ->assertSee('Rp2.500')
            ->assertSee('Diajukan oleh Budi Gudang (Logistik)');

        $this->actingAs($this->master)->get(route('master.approvals.show', ['asm_leave', $leave->id]))->assertOk()
            ->assertSee('Cuti/izin ASM')
            ->assertSee('12–13 Nov 2026')
            ->assertSee('2 hari kerja')
            ->assertSee('Demam tinggi.')
            ->assertSee('Area yang dipegang: Kota Mojokerto');
    }

    // ---------------------------------------------------------------------
    // Keputusan
    // ---------------------------------------------------------------------

    public function test_approve_and_reject_sales_account(): void
    {
        $a = $this->pendingSales('Rina Kartika');
        $b = $this->pendingSales('Fajar Hidayat', daysAgo: 1);

        // Setelah setuju -> lanjut ke pengajuan menunggu berikutnya dengan jenis sama.
        $this->approve('sales_account', $a->id)
            ->assertRedirect(route('master.approvals.show', ['sales_account', $b->id]))
            ->assertSessionHas('success', 'Pengajuan disetujui. Lanjut ke pengajuan berikutnya.');

        $a->refresh();
        $this->assertSame(User::APPROVAL_APPROVED, $a->approval_status);
        $this->assertSame($this->master->id, $a->approved_by);
        $this->assertNotNull($a->approved_at);

        // Tidak ada lagi -> kembali ke daftar.
        $this->reject('sales_account', $b->id, 'Foto KTP buram, mohon unggah ulang.')
            ->assertRedirect(route('master.approvals.index'))
            ->assertSessionHas('success', 'Pengajuan ditolak.');
        $b->refresh();
        $this->assertSame(User::APPROVAL_REJECTED, $b->approval_status);
        $this->assertSame('Foto KTP buram, mohon unggah ulang.', $b->rejection_note);

        $this->assertDatabaseHas('approval_logs', ['type' => 'sales_account', 'subject_type' => User::class, 'subject_id' => $a->id, 'action' => 'approved', 'actor_id' => $this->master->id]);
        $this->assertDatabaseHas('approval_logs', ['type' => 'sales_account', 'subject_id' => $b->id, 'action' => 'rejected', 'note' => 'Foto KTP buram, mohon unggah ulang.']);
    }

    public function test_approved_sales_can_login_rejected_cannot(): void
    {
        $a = $this->pendingSales('Rina Kartika');
        $b = $this->pendingSales('Fajar Hidayat');

        // Sebelum diputuskan: belum bisa login.
        $this->post(route('login'), ['username' => $a->username, 'password' => 'password'])->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->approve('sales_account', $a->id);
        $this->reject('sales_account', $b->id);
        auth()->logout();

        $this->post(route('login'), ['username' => $a->username, 'password' => 'password']);
        $this->assertAuthenticatedAs($a->fresh());
        auth()->logout();

        $this->post(route('login'), ['username' => $b->username, 'password' => 'password'])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_approve_and_reject_product_sku(): void
    {
        $a = $this->pendingSku('Kopi Susu 30 g');
        $b = $this->pendingSku('Teh Melati', 1);

        $this->approve('product_sku', $a->id)->assertRedirect(route('master.approvals.show', ['product_sku', $b->id]));
        $a->refresh();
        $this->assertSame(ProductApprovalStatus::Approved, $a->approval_status);
        $this->assertSame($this->master->id, $a->approved_by);

        $this->reject('product_sku', $b->id, 'Harga jual belum sesuai.')->assertRedirect(route('master.approvals.index'));
        $b->refresh();
        $this->assertSame(ProductApprovalStatus::Rejected, $b->approval_status);
        $this->assertSame('Harga jual belum sesuai.', $b->rejection_note);

        $this->assertSame(2, ApprovalLog::where('type', 'product_sku')->count());

        // Riwayat tampil di halaman tinjau.
        $this->actingAs($this->master)->get(route('master.approvals.show', ['product_sku', $b->id]))
            ->assertSee('Ditolak oleh')
            ->assertSee('Harga jual belum sesuai.')
            ->assertSee('oleh Master Utama')
            ->assertDontSee('Ya, tolak');
    }

    public function test_approve_and_reject_asm_leave(): void
    {
        $a = $this->asmLeave(daysAgo: 2, type: 'cuti');
        $b = $this->asmLeave(daysAgo: 1, type: 'izin');

        $this->approve('asm_leave', $a->id)->assertRedirect(route('master.approvals.show', ['asm_leave', $b->id]));
        $a->refresh();
        $this->assertSame(LeaveStatus::Approved, $a->status);
        $this->assertSame($this->master->id, $a->approver_id);
        $this->assertNotNull($a->decided_at);

        $this->reject('asm_leave', $b->id, 'Bentrok dengan jadwal audit.');
        $b->refresh();
        $this->assertSame(LeaveStatus::Rejected, $b->status);
        $this->assertSame('Bentrok dengan jadwal audit.', $b->rejection_note);
        $this->assertSame(2, ApprovalLog::where('type', 'asm_leave')->count());
    }

    /** @return array<string, array{0: mixed}> */
    public static function badNotes(): array
    {
        return ['kosong' => [null], 'spasi' => ['    '], 'pendek' => ['oke']];
    }

    #[DataProvider('badNotes')]
    public function test_reject_requires_note(mixed $note): void
    {
        $sku = $this->pendingSku();

        $this->reject('product_sku', $sku->id, $note)
            ->assertRedirect(route('master.approvals.show', ['product_sku', $sku->id]))
            ->assertSessionHasErrors('note');

        $this->assertSame(ProductApprovalStatus::Pending, $sku->fresh()->approval_status);
        $this->assertSame(0, ApprovalLog::count());
    }

    public function test_deciding_an_already_decided_item_is_refused(): void
    {
        $sku = $this->pendingSku();
        $this->approve('product_sku', $sku->id);

        $this->reject('product_sku', $sku->id)
            ->assertRedirect(route('master.approvals.show', ['product_sku', $sku->id]))
            ->assertSessionHas('error', 'Pengajuan ini sudah diputuskan sebelumnya.');
        $this->approve('product_sku', $sku->id)->assertSessionHas('error', 'Pengajuan ini sudah diputuskan sebelumnya.');

        $this->assertSame(ProductApprovalStatus::Approved, $sku->fresh()->approval_status);
        $this->assertSame(1, ApprovalLog::count());
    }

    // ---------------------------------------------------------------------
    // Statistik & menu
    // ---------------------------------------------------------------------

    public function test_stats_cards(): void
    {
        $a = $this->pendingSku('A', 3);
        $b = $this->pendingSku('B', 1);
        $this->pendingSku('C', 5);
        $this->approve('product_sku', $a->id); // 3 hari
        $this->reject('product_sku', $b->id);  // 1 hari

        $stats = $this->index()->viewData('stats');
        $this->assertSame(1, $stats['pending']);
        $this->assertSame(5, $stats['oldest_days']);
        $this->assertSame(1, $stats['approved']);
        $this->assertSame(1, $stats['rejected']);
        $this->assertSame(2.0, $stats['avg_days']);
        $this->index()->assertSee('2,0 hari')->assertSee('30 hari terakhir');
    }

    public function test_sidebar_count_and_cache_cleared_after_decision(): void
    {
        $sku = $this->pendingSku();
        $this->pendingSales();
        $this->asmLeave();

        $html = $this->actingAs($this->master)->get(route('master.dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-testid="menu-count">3</', $html);
        $this->assertStringContainsString('Approval (3 menunggu)', $html);
        $this->assertSame(3, Cache::get(ApprovalInboxService::MENU_CACHE_KEY));

        // Pengajuan baru di luar Approval: angka tetap dari cache (maks. 60 detik).
        $this->pendingSku('Baru');
        $this->assertMatchesRegularExpression('/data-testid="menu-count">3</', $this->actingAs($this->master)->get(route('master.dashboard'))->getContent());

        // Keputusan menghapus cache -> angka baru.
        $this->approve('product_sku', $sku->id);
        $this->assertNull(Cache::get(ApprovalInboxService::MENU_CACHE_KEY));
        $this->assertMatchesRegularExpression('/data-testid="menu-count">3</', $this->actingAs($this->master)->get(route('master.dashboard'))->getContent());
    }

    public function test_sidebar_has_no_count_when_nothing_pending(): void
    {
        $html = $this->actingAs($this->master)->get(route('master.dashboard'))->getContent();

        $this->assertStringContainsString('aria-label="Approval"', $html);
        $this->assertStringNotContainsString('data-testid="menu-count"', $html);
    }

    // ---------------------------------------------------------------------
    // Integrasi & query
    // ---------------------------------------------------------------------

    public function test_product_pages_link_to_review(): void
    {
        $sku = $this->pendingSku();
        $review = route('master.approvals.show', ['product_sku', $sku->id]);

        $this->actingAs($this->master)->get(route('master.products.index', ['approval' => 'pending']))
            ->assertSee($review)
            ->assertSee(route('master.approvals.index', ['jenis' => 'product_sku']));
        $this->actingAs($this->master)->get(route('master.products.show', $sku))->assertSee($review);
        $this->actingAs($this->master)->get(route('master.logistics-report.index'))
            ->assertSee($review)
            ->assertSee('Tinjau di Approval');
    }

    public function test_index_query_count_does_not_grow(): void
    {
        $count = function () {
            $this->actingAs($this->master)->get(route('master.approvals.index', ['status' => 'semua']))->assertOk();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->master)->get(route('master.approvals.index', ['status' => 'semua']))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $seed = function (int $n) {
            for ($i = 0; $i < $n; $i++) {
                $asm = User::factory()->asm()->create(['area_id' => null]);
                AsmAreaRotation::factory()->create(['asm_id' => $asm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-01']);
                $this->asmLeave($asm);
                $this->pendingSku('SKU '.uniqid());
                User::factory()->pending()->create(['area_id' => $this->kota->id, 'created_by' => $asm->id]);
                $decided = $this->pendingSku('Putus '.uniqid());
                $this->approve('product_sku', $decided->id);
            }
        };

        $seed(1);
        $few = $count();
        $seed(4);
        $this->assertSame($few, $count());
    }
}
