<?php

namespace Tests\Feature\Asm;

use App\Enums\DailyTaskStatus;
use App\Enums\VisitStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPhoto;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Check-In & Visit Outlet (ASM): check-in, radius & akurasi, outlet tanpa koordinat, satu kunjungan
 * aktif, area, sinkron task, batal, izin foto, akses. "Hari ini" = 20 Nov 2026 10:00 WIB.
 */
class VisitTest extends TestCase
{
    use RefreshDatabase;

    private const LAT = -7.4722;

    private const LNG = 112.4338;

    private User $asm;

    private Area $kota;

    private Outlet $outlet;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
        config(['visits.max_distance_meters' => 100, 'visits.max_gps_accuracy_meters' => 100, 'visits.allow_without_outlet_location' => true]);

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $this->outlet = Outlet::factory()->create(['name' => 'Toko Makmur Jaya', 'area_id' => $this->kota->id, 'latitude' => self::LAT, 'longitude' => self::LNG]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function checkInPayload(array $override = []): array
    {
        return $override + [
            'latitude' => self::LAT + 0.0003, // ±33 m
            'longitude' => self::LNG,
            'accuracy' => 12,
            'photo' => UploadedFile::fake()->image('toko.jpg', 640, 480),
        ];
    }

    private function checkIn(?Outlet $outlet = null, array $override = [], ?User $as = null)
    {
        $outlet ??= $this->outlet;

        return $this->actingAs($as ?? $this->asm)
            ->from(route('asm.visits.check-in', $outlet))
            ->post(route('asm.visits.check-in.store', $outlet), $this->checkInPayload($override));
    }

    public function test_check_in_within_radius_succeeds(): void
    {
        $this->actingAs($this->asm)->get(route('asm.visits.start'))->assertOk()->assertSee('Toko Makmur Jaya', false);
        $this->actingAs($this->asm)->get(route('asm.visits.check-in', $this->outlet))->assertOk()->assertSee('Ambil Foto Toko')->assertSee('Kunjungan tanpa task.');

        $this->checkIn()->assertRedirect(route('asm.visits.index'))->assertSessionHas('success');

        $visit = Visit::sole();
        $this->assertSame($this->asm->id, $visit->user_id);
        $this->assertSame($this->kota->id, $visit->area_id);
        $this->assertSame(VisitStatus::Berjalan, $visit->status);
        $this->assertNull($visit->daily_task_id);
        $this->assertEqualsWithDelta(33.4, $visit->check_in_distance, 0.5);
        $this->assertTrue($visit->check_in_at->equalTo(now())); // jam server
        $this->assertStringStartsWith('visits/', $visit->check_in_photo_path);
        Storage::disk('local')->assertExists($visit->check_in_photo_path);

        // Halaman index: kartu berjalan, Mulai Kunjungan nonaktif, titik hijau di menu.
        $this->actingAs($this->asm)->get(route('asm.visits.index'))
            ->assertOk()
            ->assertSee('Kunjungan berjalan')
            ->assertSee('Isi Laporan &amp; Selesai', false)
            ->assertSee('Batalkan kunjungan')
            ->assertSee('aria-disabled="true"', false)
            ->assertSee('data-testid="menu-dot-visits"', false)
            ->assertSee('data-testid="bottom-dot-visits"', false);
    }

    public function test_rejected_outside_radius_and_with_poor_accuracy(): void
    {
        $this->checkIn(null, ['latitude' => self::LAT + 0.002])->assertSessionHasErrors('location'); // ±222 m
        $this->checkIn(null, ['accuracy' => 150])->assertSessionHasErrors('accuracy');
        $this->checkIn(null, ['latitude' => 'abc', 'photo' => null])->assertSessionHasErrors(['latitude', 'photo']);
        $this->checkIn(null, ['photo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');

        $this->assertSame(0, Visit::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_outlet_without_location_follows_config(): void
    {
        $noPoint = Outlet::factory()->withoutLocation()->create(['area_id' => $this->kota->id]);

        config(['visits.allow_without_outlet_location' => false]);
        $this->checkIn($noPoint)->assertSessionHasErrors('location');
        $this->assertSame(0, Visit::count());

        config(['visits.allow_without_outlet_location' => true]);
        $this->checkIn($noPoint)->assertSessionHasNoErrors();
        $visit = Visit::sole();
        $this->assertTrue($visit->no_outlet_location);
        $this->assertNull($visit->check_in_distance);

        $this->actingAs($this->asm)->get(route('asm.visits.index'))->assertSee('Tanpa titik lokasi');
    }

    public function test_cannot_have_two_running_visits(): void
    {
        $other = Outlet::factory()->create(['area_id' => $this->kota->id, 'latitude' => self::LAT, 'longitude' => self::LNG]);

        $this->checkIn()->assertSessionHasNoErrors();
        $this->checkIn($other)->assertSessionHasErrors('visit');
        $this->assertSame(1, Visit::count());

        // Halaman pilih outlet & check-in dialihkan selama ada kunjungan berjalan.
        $this->actingAs($this->asm)->get(route('asm.visits.start'))->assertRedirect(route('asm.visits.index'));
        $this->actingAs($this->asm)->get(route('asm.visits.check-in', $other))->assertRedirect(route('asm.visits.index'));
    }

    public function test_outlet_outside_asm_area_is_404(): void
    {
        $foreign = Outlet::factory()->create(['area_id' => Area::factory()->create()->id, 'latitude' => self::LAT, 'longitude' => self::LNG]);
        $inactive = Outlet::factory()->inactive()->create(['area_id' => $this->kota->id, 'latitude' => self::LAT, 'longitude' => self::LNG]);

        foreach ([$foreign, $inactive] as $outlet) {
            $this->actingAs($this->asm)->get(route('asm.visits.check-in', $outlet))->assertNotFound();
            $this->checkIn($outlet)->assertNotFound();
        }
        $this->actingAs($this->asm)->get(route('asm.visits.start'))->assertDontSee($foreign->name);
        $this->assertSame(0, Visit::count());
    }

    public function test_linked_task_becomes_running_then_done(): void
    {
        $task = DailyTask::factory()->create(['outlet_id' => $this->outlet->id, 'area_id' => $this->kota->id, 'sales_id' => $this->asm->id, 'task_date' => '2026-11-20', 'sequence' => 2]);

        $this->actingAs($this->asm)->get(route('asm.visits.check-in', $this->outlet))->assertSee('Task hari ini, urutan 2');
        $this->checkIn()->assertSessionHasNoErrors();

        $visit = Visit::sole();
        $this->assertSame($task->id, $visit->daily_task_id);
        $this->assertSame(DailyTaskStatus::Berjalan, $task->refresh()->status);
        $this->assertNotNull($task->checked_in_at);

        $this->actingAs($this->asm)->get(route('asm.visits.report', $visit))->assertOk()->assertSee('Hasil kunjungan');

        // Lainnya tanpa catatan ditolak; maks 3 foto.
        $this->actingAs($this->asm)->post(route('asm.visits.finish', $visit), ['result' => 'lainnya', 'notes' => ''])->assertSessionHasErrors('notes');
        $this->actingAs($this->asm)->post(route('asm.visits.finish', $visit), [
            'result' => 'ada_order', 'photos' => array_map(fn () => UploadedFile::fake()->image('x.jpg'), range(1, 4)),
        ])->assertSessionHasErrors('photos');

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:30:00', 'Asia/Jakarta'));
        $this->actingAs($this->asm)->post(route('asm.visits.finish', $visit), [
            'result' => 'ada_order', 'notes' => 'Order 5 karton', 'latitude' => self::LAT, 'longitude' => self::LNG,
            'photos' => [UploadedFile::fake()->image('rak.jpg')],
        ])->assertRedirect(route('asm.visits.index'))->assertSessionHas('success');

        $visit->refresh();
        $this->assertSame(VisitStatus::Selesai, $visit->status);
        $this->assertSame('Ada order', $visit->result_label);
        $this->assertSame('30 menit', $visit->duration_label);
        $this->assertCount(1, $visit->photos);
        $this->assertSame(DailyTaskStatus::Selesai, $task->refresh()->status);
        $this->assertNotNull($task->completed_at);

        $this->actingAs($this->asm)->get(route('asm.visits.show', $visit))
            ->assertOk()->assertSee('Order 5 karton')->assertSee('Urutan 2')->assertSee(route('visits.check-in-photo', $visit), false);
        $this->actingAs($this->asm)->get(route('asm.visits.index'))->assertSee('Ada order')->assertSee('30 menit');
    }

    public function test_cancel_returns_task_to_scheduled(): void
    {
        $task = DailyTask::factory()->create(['outlet_id' => $this->outlet->id, 'area_id' => $this->kota->id, 'sales_id' => $this->asm->id, 'task_date' => '2026-11-20']);
        $this->checkIn()->assertSessionHasNoErrors();
        $visit = Visit::sole();

        $this->actingAs($this->asm)->post(route('asm.visits.cancel', $visit), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->asm)->post(route('asm.visits.cancel', $visit), ['reason' => 'Salah outlet'])
            ->assertRedirect(route('asm.visits.index'))->assertSessionHas('success');

        $visit->refresh();
        $this->assertSame(VisitStatus::Dibatalkan, $visit->status);
        $this->assertSame('Salah outlet', $visit->cancel_reason);
        $task->refresh();
        $this->assertSame(DailyTaskStatus::Dijadwalkan, $task->status);
        $this->assertNull($task->checked_in_at);

        // Laporan kunjungan yang dibatalkan dialihkan ke detail.
        $this->actingAs($this->asm)->get(route('asm.visits.report', $visit))->assertRedirect(route('asm.visits.show', $visit));
    }

    public function test_photos_are_private_to_owner_superior_and_master(): void
    {
        $sales = User::factory()->create(['asm_id' => $this->asm->id]);
        $visit = Visit::factory()->create(['user_id' => $sales->id, 'outlet_id' => $this->outlet->id, 'check_in_photo_path' => 'visits/x/check-in.jpg']);
        $photo = VisitPhoto::create(['visit_id' => $visit->id, 'path' => 'visits/x/extra.jpg']);
        Storage::disk('local')->put('visits/x/check-in.jpg', 'img');
        Storage::disk('local')->put('visits/x/extra.jpg', 'img');

        foreach ([$sales, $this->asm, User::factory()->master()->create()] as $allowed) {
            $this->actingAs($allowed)->get(route('visits.check-in-photo', $visit))->assertOk();
            $this->actingAs($allowed)->get(route('visits.photos.show', $photo))->assertOk();
        }

        $otherAsm = User::factory()->asm()->create();
        $otherSales = User::factory()->create(['asm_id' => $this->asm->id]);
        foreach ([$otherAsm, $otherSales, User::factory()->logistik()->create()] as $denied) {
            $this->actingAs($denied)->get(route('visits.check-in-photo', $visit))->assertForbidden();
            $this->actingAs($denied)->get(route('visits.photos.show', $photo))->assertForbidden();
        }

        // Detail & aksi: kunjungan orang lain -> 404 untuk ASM lain; ASM atasan boleh melihat detail, tidak boleh mengubah.
        $this->actingAs($otherAsm)->get(route('asm.visits.show', $visit))->assertNotFound();
        $this->actingAs($this->asm)->get(route('asm.visits.show', $visit))->assertOk();
        $this->actingAs($this->asm)->post(route('asm.visits.cancel', $visit), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($this->asm)->post(route('asm.visits.finish', $visit), ['result' => 'ada_order'])->assertNotFound();
        $this->assertSame(VisitStatus::Berjalan, $visit->refresh()->status);

        $this->assertStringNotContainsString('/storage/', $visit->check_in_photo_url);
    }

    public function test_other_roles_forbidden(): void
    {
        foreach ([User::factory()->master()->create(), User::factory()->create(), User::factory()->logistik()->create()] as $user) {
            $this->actingAs($user)->get(route('asm.visits.index'))->assertForbidden();
            $this->actingAs($user)->get(route('asm.visits.start'))->assertForbidden();
            $this->checkIn(null, [], $user)->assertForbidden();
        }
        $this->assertSame(0, Visit::count());
    }

    public function test_asm_without_area_cannot_start(): void
    {
        $asm = User::factory()->asm()->create(['area_id' => null]);

        $this->actingAs($asm)->get(route('asm.visits.index'))->assertOk()->assertSee('Anda belum ditugaskan ke area mana pun');
        $this->actingAs($asm)->get(route('asm.visits.start'))->assertRedirect(route('asm.visits.index'));
        $this->actingAs($asm)->get(route('asm.visits.check-in', $this->outlet))->assertNotFound();
    }
}
