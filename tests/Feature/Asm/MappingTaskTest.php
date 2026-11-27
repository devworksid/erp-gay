<?php

namespace Tests\Feature\Asm;

use App\Enums\DailyTaskStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\SalesAreaRotation;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mapping Task (ASM): buat banyak task, aturan area/tanggal, ubah/batalkan/hapus, urutan,
 * salin jadwal, kepemilikan & akses. "Hari ini" = Jumat 20 Nov 2026 10:00 WIB.
 */
class MappingTaskTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-11-20';

    private const TOMORROW = '2026-11-21';

    private User $asm;

    private Area $kota;

    private Area $sooko;

    private Area $lain;

    private User $andi;

    private User $budi;

    private Outlet $o1;

    private Outlet $o2;

    private Outlet $oSooko;

    private Outlet $oLain;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);
        $this->lain = Area::factory()->create(['name' => 'Area Lain']);

        $this->asm = User::factory()->asm()->create(['area_id' => null]);
        foreach ([$this->kota, $this->sooko] as $area) {
            AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $area->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        }

        // Andi: area tugas Kota (tanpa rotasi). Budi: area tugas Sooko.
        $this->andi = User::factory()->create(['name' => 'Andi', 'asm_id' => $this->asm->id, 'area_id' => $this->kota->id]);
        $this->budi = User::factory()->create(['name' => 'Budi', 'asm_id' => $this->asm->id, 'area_id' => $this->sooko->id]);

        $this->o1 = Outlet::factory()->create(['name' => 'Toko Satu', 'area_id' => $this->kota->id]);
        $this->o2 = Outlet::factory()->create(['name' => 'Toko Dua', 'area_id' => $this->kota->id]);
        $this->oSooko = Outlet::factory()->create(['name' => 'Toko Sooko', 'area_id' => $this->sooko->id]);
        $this->oLain = Outlet::factory()->create(['name' => 'Toko Lain', 'area_id' => $this->lain->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return $override + [
            'task_date' => self::TODAY,
            'sales_id' => $this->andi->id,
            'outlet_ids' => [$this->o1->id, $this->o2->id],
            'notes' => 'Tawarkan produk baru',
        ];
    }

    private function task(array $attributes = []): DailyTask
    {
        return DailyTask::factory()->create($attributes + [
            'task_date' => self::TODAY,
            'outlet_id' => $this->o1->id,
            'area_id' => $this->kota->id,
            'sales_id' => $this->andi->id,
            'asm_id' => $this->asm->id,
            'created_by' => $this->asm->id,
            'sequence' => 1,
        ]);
    }

    // ------------------------------------------------------------------
    // Buat
    // ------------------------------------------------------------------

    public function test_asm_creates_many_tasks_at_once_and_skips_duplicates(): void
    {
        $this->actingAs($this->asm)->post(route('asm.mapping-tasks.store'), $this->payload())
            ->assertRedirect(route('asm.mapping-tasks.index', ['date' => self::TODAY]))
            ->assertSessionHas('success', '2 task dibuat, 0 dilewati (sudah ada).');

        $tasks = DailyTask::orderBy('sequence')->get();
        $this->assertCount(2, $tasks);
        $this->assertSame([1, 2], $tasks->pluck('sequence')->all());
        foreach ($tasks as $task) {
            $this->assertSame(DailyTaskStatus::Dijadwalkan, $task->status);
            $this->assertSame($this->kota->id, $task->area_id);
            $this->assertSame($this->asm->id, $task->asm_id);
            $this->assertSame($this->asm->id, $task->created_by);
            $this->assertSame('Tawarkan produk baru', $task->notes);
        }

        // Kirim ulang + 1 outlet baru: duplikat dilewati, urutan melanjutkan.
        $o3 = Outlet::factory()->create(['area_id' => $this->kota->id]);
        $this->actingAs($this->asm)->post(route('asm.mapping-tasks.store'), $this->payload(['outlet_ids' => [$this->o1->id, $o3->id]]))
            ->assertSessionHas('success', '1 task dibuat, 1 dilewati (sudah ada).');
        $this->assertSame(3, DailyTask::where('outlet_id', $o3->id)->value('sequence'));
        $this->assertSame(3, DailyTask::count());
    }

    public function test_outlet_outside_sales_area_on_that_date_is_rejected(): void
    {
        // Outlet Sooko bukan area Andi; outlet Area Lain bukan area ASM.
        foreach ([$this->oSooko, $this->oLain] as $outlet) {
            $this->actingAs($this->asm)->from(route('asm.mapping-tasks.create'))
                ->post(route('asm.mapping-tasks.store'), $this->payload(['outlet_ids' => [$this->o1->id, $outlet->id]]))
                ->assertSessionHasErrors('outlet_ids');
        }

        // Outlet nonaktif juga ditolak.
        $inactive = Outlet::factory()->inactive()->create(['area_id' => $this->kota->id]);
        $this->actingAs($this->asm)->post(route('asm.mapping-tasks.store'), $this->payload(['outlet_ids' => [$inactive->id]]))
            ->assertSessionHasErrors('outlet_ids');

        // Rotasi: mulai 25 Nov Andi pindah ke Sooko -> outlet Sooko boleh, outlet Kota tidak.
        SalesAreaRotation::factory()->create(['sales_id' => $this->andi->id, 'area_id' => $this->sooko->id, 'start_date' => '2026-11-25', 'end_date' => null]);
        $this->actingAs($this->asm)->post(route('asm.mapping-tasks.store'), $this->payload(['task_date' => '2026-11-25', 'outlet_ids' => [$this->o1->id]]))
            ->assertSessionHasErrors('outlet_ids');
        $this->actingAs($this->asm)->post(route('asm.mapping-tasks.store'), $this->payload(['task_date' => '2026-11-25', 'outlet_ids' => [$this->oSooko->id]]))
            ->assertSessionHasNoErrors();
        $this->assertSame($this->sooko->id, DailyTask::sole()->area_id);

        // Area sales pada tanggal itu bukan area ASM -> ditolak.
        SalesAreaRotation::factory()->create(['sales_id' => $this->budi->id, 'area_id' => $this->lain->id, 'start_date' => self::TODAY, 'end_date' => null]);
        $this->actingAs($this->asm)->post(route('asm.mapping-tasks.store'), $this->payload(['sales_id' => $this->budi->id, 'outlet_ids' => [$this->oLain->id]]))
            ->assertSessionHasErrors('sales_id');

        $this->assertSame(1, DailyTask::count());
    }

    public function test_past_date_and_foreign_sales_are_rejected(): void
    {
        $this->actingAs($this->asm)->post(route('asm.mapping-tasks.store'), $this->payload(['task_date' => '2026-11-19']))
            ->assertSessionHasErrors(['task_date' => 'Tanggal task minimal hari ini.']);

        $otherSales = User::factory()->create(['asm_id' => User::factory()->asm()->create()->id, 'area_id' => $this->kota->id]);
        $inactive = User::factory()->inactive()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id]);
        foreach ([$otherSales, $inactive] as $sales) {
            $this->actingAs($this->asm)->post(route('asm.mapping-tasks.store'), $this->payload(['sales_id' => $sales->id]))
                ->assertSessionHasErrors('sales_id');
        }

        $this->assertSame(0, DailyTask::count());
    }

    public function test_create_page_lists_outlets_in_sales_area_and_marks_existing(): void
    {
        $this->task(['outlet_id' => $this->o1->id]);
        // "Terakhir dikunjungi" dari visits selesai (oleh siapa pun); batal / task selesai tanpa kunjungan tidak dihitung.
        Visit::factory()->finished()->create(['outlet_id' => $this->o2->id, 'user_id' => $this->andi->id, 'check_in_at' => Carbon::parse('2026-11-08 09:00', 'Asia/Jakarta')->utc()]);
        Visit::factory()->finished()->create(['outlet_id' => $this->o2->id, 'user_id' => $this->asm->id, 'check_in_at' => Carbon::parse('2026-11-10 09:00', 'Asia/Jakarta')->utc()]);
        Visit::factory()->cancelled()->create(['outlet_id' => $this->o2->id, 'user_id' => $this->andi->id, 'check_in_at' => Carbon::parse('2026-11-12 09:00', 'Asia/Jakarta')->utc()]);
        DailyTask::factory()->done()->create(['task_date' => '2026-11-11', 'outlet_id' => $this->o1->id, 'area_id' => $this->kota->id, 'sales_id' => $this->budi->id]);

        $this->actingAs($this->asm)->get(route('asm.mapping-tasks.create', ['sales_id' => $this->andi->id, 'date' => self::TODAY]))
            ->assertOk()
            ->assertSee('Outlet di Kota Mojokerto')
            ->assertSee('Toko Satu')
            ->assertSee('Toko Dua')
            ->assertDontSee('Toko Sooko')
            ->assertDontSee('Toko Lain')
            ->assertSee('Paling lama tidak dikunjungi')
            ->assertViewHas('outlets', function ($rows) {
                $byId = $rows->keyBy('id');

                return $byId[$this->o1->id]['taken'] === true
                    && $byId[$this->o2->id]['taken'] === false
                    && $byId[$this->o2->id]['lastVisit'] === '10 Nov 2026'
                    && $byId[$this->o2->id]['lastVisitAt'] === Carbon::parse('2026-11-10 09:00', 'Asia/Jakarta')->getTimestamp()
                    && $byId[$this->o1->id]['lastVisit'] === null;
            });

        // Tanpa sales dipilih: hanya ajakan memilih sales.
        $this->actingAs($this->asm)->get(route('asm.mapping-tasks.create'))
            ->assertOk()->assertSee('Pilih sales untuk menampilkan outlet di areanya.');
    }

    // ------------------------------------------------------------------
    // Ubah, batalkan, hapus
    // ------------------------------------------------------------------

    public function test_update_follows_status_and_date_rules(): void
    {
        $task = $this->task();

        $this->actingAs($this->asm)->get(route('asm.mapping-tasks.edit', $task))->assertOk()->assertSee('Data task');
        $this->actingAs($this->asm)->put(route('asm.mapping-tasks.update', $task), [
            'task_date' => self::TODAY, 'outlet_id' => $this->o2->id, 'sequence' => 4, 'notes' => 'Ganti outlet',
        ])->assertRedirect(route('asm.mapping-tasks.index', ['date' => self::TODAY]))->assertSessionHas('success');

        $task->refresh();
        $this->assertSame($this->o2->id, $task->outlet_id);
        $this->assertSame(4, $task->sequence);
        $this->assertSame('Ganti outlet', $task->notes);

        // Outlet di luar area -> error; tanggal lewat -> error.
        $this->actingAs($this->asm)->put(route('asm.mapping-tasks.update', $task), ['task_date' => self::TODAY, 'outlet_id' => $this->oSooko->id])
            ->assertSessionHasErrors('outlet_id');
        $this->actingAs($this->asm)->put(route('asm.mapping-tasks.update', $task), ['task_date' => '2026-11-19', 'outlet_id' => $this->o2->id])
            ->assertSessionHasErrors('task_date');

        // Pindah tanggal tanpa ubah urutan -> urutan terakhir tanggal tujuan.
        $this->task(['task_date' => self::TOMORROW, 'outlet_id' => $this->o1->id, 'sequence' => 2]);
        $this->actingAs($this->asm)->put(route('asm.mapping-tasks.update', $task), ['task_date' => self::TOMORROW, 'outlet_id' => $this->o2->id, 'sequence' => 4])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, $task->refresh()->sequence);

        // Read-only: berjalan, selesai, dibatalkan, terlewat.
        foreach ([
            $this->task(['outlet_id' => $this->o1->id, 'status' => 'berjalan']),
            DailyTask::factory()->done()->create(['task_date' => '2026-11-22', 'outlet_id' => $this->o1->id, 'area_id' => $this->kota->id, 'sales_id' => $this->andi->id, 'asm_id' => $this->asm->id]),
            DailyTask::factory()->cancelled()->create(['task_date' => '2026-11-23', 'outlet_id' => $this->o1->id, 'area_id' => $this->kota->id, 'sales_id' => $this->andi->id, 'asm_id' => $this->asm->id]),
            $this->task(['task_date' => '2026-11-19']), // terlewat
        ] as $locked) {
            $this->actingAs($this->asm)->get(route('asm.mapping-tasks.edit', $locked))->assertRedirect()->assertSessionHas('error');
            $this->actingAs($this->asm)->put(route('asm.mapping-tasks.update', $locked), ['task_date' => self::TOMORROW, 'outlet_id' => $this->o2->id, 'notes' => 'x'])
                ->assertSessionHas('error');
            $this->assertNotSame('x', $locked->refresh()->notes);
        }
    }

    public function test_cancel_requires_reason_and_only_for_scheduled_from_today(): void
    {
        $task = $this->task();

        $this->actingAs($this->asm)->patch(route('asm.mapping-tasks.cancel', $task), ['cancelled_reason' => '  '])
            ->assertSessionHasErrors('cancelled_reason');
        $this->actingAs($this->asm)->patch(route('asm.mapping-tasks.cancel', $task), ['cancelled_reason' => 'Toko tutup'])
            ->assertSessionHas('success');
        $task->refresh();
        $this->assertSame(DailyTaskStatus::Dibatalkan, $task->status);
        $this->assertSame('Toko tutup', $task->cancelled_reason);

        // Sudah dibatalkan / terlewat / selesai -> tidak bisa.
        $missed = $this->task(['task_date' => '2026-11-19']);
        $done = DailyTask::factory()->done()->create(['outlet_id' => $this->o2->id, 'area_id' => $this->kota->id, 'sales_id' => $this->andi->id, 'asm_id' => $this->asm->id]);
        foreach ([$task, $missed, $done] as $locked) {
            $before = $locked->refresh()->status;
            $this->actingAs($this->asm)->patch(route('asm.mapping-tasks.cancel', $locked), ['cancelled_reason' => 'Coba'])
                ->assertSessionHas('error');
            $this->assertSame($before, $locked->refresh()->status);
        }
    }

    public function test_delete_only_for_scheduled_tasks_from_tomorrow(): void
    {
        $today = $this->task();
        $tomorrow = $this->task(['task_date' => self::TOMORROW]);
        $doneTomorrow = DailyTask::factory()->done()->create(['task_date' => self::TOMORROW, 'outlet_id' => $this->o2->id, 'area_id' => $this->kota->id, 'sales_id' => $this->andi->id, 'asm_id' => $this->asm->id]);

        $this->actingAs($this->asm)->delete(route('asm.mapping-tasks.destroy', $today))->assertSessionHas('error');
        $this->actingAs($this->asm)->delete(route('asm.mapping-tasks.destroy', $doneTomorrow))->assertSessionHas('error');
        $this->actingAs($this->asm)->delete(route('asm.mapping-tasks.destroy', $tomorrow))->assertSessionHas('success');

        $this->assertModelExists($today);
        $this->assertModelExists($doneTomorrow);
        $this->assertModelMissing($tomorrow);
    }

    // ------------------------------------------------------------------
    // Urutan
    // ------------------------------------------------------------------

    public function test_reorder_saves_new_order_and_keeps_locked_tasks_in_place(): void
    {
        $o3 = Outlet::factory()->create(['area_id' => $this->kota->id]);
        $a = $this->task(['outlet_id' => $this->o1->id, 'sequence' => 1]);
        $b = $this->task(['outlet_id' => $this->o2->id, 'sequence' => 2, 'status' => 'selesai']);
        $c = $this->task(['outlet_id' => $o3->id, 'sequence' => 3]);

        $this->actingAs($this->asm)->postJson(route('asm.mapping-tasks.reorder'), [
            'sales_id' => $this->andi->id, 'date' => self::TODAY, 'ids' => [$c->id, $a->id],
        ])->assertOk()->assertJson(['message' => 'Urutan disimpan.']);

        $this->assertSame([1, 2, 3], [$c->refresh()->sequence, $b->refresh()->sequence, $a->refresh()->sequence]);

        // Daftar tidak lengkap / berisi task terkunci -> 422.
        $this->actingAs($this->asm)->postJson(route('asm.mapping-tasks.reorder'), ['sales_id' => $this->andi->id, 'date' => self::TODAY, 'ids' => [$a->id]])
            ->assertStatus(422)->assertJsonValidationErrors('ids');
        $this->actingAs($this->asm)->postJson(route('asm.mapping-tasks.reorder'), ['sales_id' => $this->andi->id, 'date' => self::TODAY, 'ids' => [$a->id, $b->id, $c->id]])
            ->assertStatus(422);

        // Sales milik ASM lain -> 404.
        $foreign = User::factory()->create(['asm_id' => User::factory()->asm()->create()->id]);
        $this->actingAs($this->asm)->postJson(route('asm.mapping-tasks.reorder'), ['sales_id' => $foreign->id, 'date' => self::TODAY, 'ids' => [$a->id]])
            ->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Salin jadwal
    // ------------------------------------------------------------------

    public function test_copy_schedule_only_copies_valid_tasks(): void
    {
        $from = '2026-11-19';
        $inactive = Outlet::factory()->create(['name' => 'Toko Tutup', 'area_id' => $this->kota->id]);
        $o3 = Outlet::factory()->create(['name' => 'Toko Tiga', 'area_id' => $this->kota->id]);

        $this->task(['task_date' => $from, 'outlet_id' => $this->o1->id, 'sequence' => 1, 'notes' => 'Bawa brosur', 'status' => 'selesai']);
        $this->task(['task_date' => $from, 'outlet_id' => $inactive->id, 'sequence' => 2]);
        $this->task(['task_date' => $from, 'outlet_id' => $this->o2->id, 'sequence' => 3]);
        $this->task(['task_date' => $from, 'outlet_id' => $o3->id, 'sequence' => 4, 'status' => 'dibatalkan']);
        // Budi: outlet Sooko, tapi mulai besok Budi pindah ke Kota.
        $this->task(['task_date' => $from, 'outlet_id' => $this->oSooko->id, 'sales_id' => $this->budi->id, 'area_id' => $this->sooko->id]);
        SalesAreaRotation::factory()->create(['sales_id' => $this->budi->id, 'area_id' => $this->kota->id, 'start_date' => self::TOMORROW, 'end_date' => null]);

        $inactive->update(['is_active' => false]);
        $this->task(['task_date' => self::TOMORROW, 'outlet_id' => $this->o2->id, 'sequence' => 1]); // sudah ada

        $this->actingAs($this->asm)->get(route('asm.mapping-tasks.copy', ['from' => $from, 'to' => self::TOMORROW]))
            ->assertOk()->assertSee('1 disalin')->assertSee('outlet nonaktif')->assertSee('pindah area');

        $this->actingAs($this->asm)->post(route('asm.mapping-tasks.copy.store'), [
            'from' => $from, 'to' => self::TOMORROW, 'sales_ids' => [$this->andi->id, $this->budi->id],
        ])->assertRedirect(route('asm.mapping-tasks.index', ['date' => self::TOMORROW]))
            ->assertSessionHas('success', '1 task disalin, 3 dilewati.')
            ->assertSessionHas('copySkipped', fn ($rows) => collect($rows)->flatMap(fn ($r) => array_column($r['items'], 'reason'))->sort()->values()->all()
                === ['outlet nonaktif', 'pindah area', 'sudah ada']);

        $copied = DailyTask::onDate(self::TOMORROW)->where('outlet_id', $this->o1->id)->sole();
        $this->assertSame(DailyTaskStatus::Dijadwalkan, $copied->status);
        $this->assertSame('Bawa brosur', $copied->notes);
        $this->assertSame(2, $copied->sequence);
        $this->assertSame(2, DailyTask::onDate(self::TOMORROW)->count());

        // Tanggal tujuan lewat / sama dengan asal -> ditolak.
        $this->actingAs($this->asm)->post(route('asm.mapping-tasks.copy.store'), ['from' => $from, 'to' => $from, 'sales_ids' => [$this->andi->id]])
            ->assertSessionHasErrors('to');
    }

    // ------------------------------------------------------------------
    // Akses & tampilan
    // ------------------------------------------------------------------

    public function test_task_of_other_asm_is_404_and_other_roles_are_403(): void
    {
        $otherAsm = User::factory()->asm()->create();
        $foreign = $this->task(['task_date' => self::TOMORROW, 'asm_id' => $otherAsm->id]);

        $this->actingAs($this->asm)->get(route('asm.mapping-tasks.edit', $foreign))->assertNotFound();
        $this->actingAs($this->asm)->put(route('asm.mapping-tasks.update', $foreign), ['task_date' => self::TOMORROW, 'outlet_id' => $this->o1->id])->assertNotFound();
        $this->actingAs($this->asm)->patch(route('asm.mapping-tasks.cancel', $foreign), ['cancelled_reason' => 'x'])->assertNotFound();
        $this->actingAs($this->asm)->delete(route('asm.mapping-tasks.destroy', $foreign))->assertNotFound();
        $this->assertModelExists($foreign);

        foreach ([User::factory()->master()->create(), $this->andi, User::factory()->logistik()->create()] as $user) {
            $this->actingAs($user)->get(route('asm.mapping-tasks.index'))->assertForbidden();
            $this->actingAs($user)->post(route('asm.mapping-tasks.store'), $this->payload())->assertForbidden();
        }
    }

    public function test_index_groups_tasks_per_sales(): void
    {
        $this->task(['outlet_id' => $this->o1->id, 'sequence' => 1, 'notes' => 'Cek stok']);
        $this->task(['outlet_id' => $this->o2->id, 'sequence' => 2, 'status' => 'selesai', 'completed_at' => now()]);

        $this->actingAs($this->asm)->get(route('asm.mapping-tasks.index'))
            ->assertOk()
            ->assertSee('Mapping Task')
            ->assertSee('Salin Jadwal')
            ->assertSee('Andi')
            ->assertSee('Kota Mojokerto')
            ->assertSee('1/2 selesai')
            ->assertSee('Toko Satu')
            ->assertSee('Cek stok')
            ->assertSee('Naikkan urutan Toko Satu')
            ->assertSee('Belum ada task:')
            ->assertSee(e(route('asm.mapping-tasks.create', ['sales_id' => $this->budi->id, 'date' => self::TODAY])), false);

        // Filter status: tombol urutan disembunyikan.
        $this->actingAs($this->asm)->get(route('asm.mapping-tasks.index', ['status' => 'selesai']))
            ->assertOk()->assertSee('Toko Dua')->assertDontSee('Toko Satu')->assertDontSee('Naikkan urutan');
    }

    public function test_index_shows_alert_without_area(): void
    {
        $asm = User::factory()->asm()->create(['area_id' => null]);

        $this->actingAs($asm)->get(route('asm.mapping-tasks.index'))
            ->assertOk()->assertSee('Anda belum ditugaskan ke area mana pun')->assertSee('aria-disabled="true"', false);
        $this->actingAs($asm)->get(route('asm.mapping-tasks.create'))->assertRedirect(route('asm.mapping-tasks.index'));
    }

    public function test_created_tasks_appear_on_master_daily_task_page(): void
    {
        $this->actingAs($this->asm)->post(route('asm.mapping-tasks.store'), $this->payload())->assertSessionHasNoErrors();

        $this->actingAs(User::factory()->master()->create())->get(route('master.daily-tasks.index'))
            ->assertOk()
            ->assertSee('Kota Mojokerto')
            ->assertSee('Toko Satu')
            ->assertSee('Toko Dua')
            ->assertSee('Andi');
    }
}
