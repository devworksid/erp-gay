<?php

namespace Tests\Feature\Asm;

use App\Enums\RequestStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tagging Map ASM: data outlet area ASM (+ pengajuan pending, penolakan, titik kunjungan terakhir),
 * pengajuan lokasi lewat approval master, akses. "Hari ini" = 20 Nov 2026 10:00 WIB.
 */
class TaggingMapTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $asm;

    private Area $kota;

    private Outlet $mapped;

    private Outlet $unmapped;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', self::TZ));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-01', 'end_date' => null]);

        $this->mapped = Outlet::factory()->create(['name' => 'Toko Makmur Jaya', 'area_id' => $this->kota->id, 'latitude' => -7.4722, 'longitude' => 112.4338]);
        $this->unmapped = Outlet::factory()->withoutLocation()->create(['name' => 'Toko Tanpa Titik', 'area_id' => $this->kota->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function request(Outlet $outlet, array $payload = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->asm)->postJson(route('asm.tagging-map.location-request', $outlet), $payload + [
            'latitude' => -7.4801234, 'longitude' => 112.4405678, 'reason' => 'Toko pindah ke seberang jalan',
        ]);
    }

    public function test_page_renders_with_shared_map_component(): void
    {
        $this->actingAs($this->asm)->get(route('asm.tagging-map.index'))
            ->assertOk()
            ->assertSee('Lihat dan tandai lokasi outlet di area Anda.')
            ->assertSee('x-data="taggingMap(', false)
            ->assertSee('location-request', false)
            ->assertSee('Ajukan lokasi')
            ->assertSee('Kota Mojokerto')
            ->assertDontSee('map-aktif', false);

        $noArea = User::factory()->asm()->create(['area_id' => null]);
        $this->actingAs($noArea)->get(route('asm.tagging-map.index'))->assertOk()->assertSee('Anda belum ditugaskan ke area mana pun');
        $this->actingAs($noArea)->getJson(route('asm.tagging-map.outlets'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_json_contains_only_active_outlets_in_asm_area_with_extras(): void
    {
        Outlet::factory()->create(['name' => 'Toko Area Lain', 'area_id' => Area::factory()->create()->id]);
        Outlet::factory()->inactive()->create(['name' => 'Toko Nonaktif', 'area_id' => $this->kota->id]);

        $pending = OutletChangeRequest::create([
            'outlet_id' => $this->mapped->id, 'submitted_by' => $this->asm->id,
            'changes' => ['latitude' => ['old' => '-7.4722000', 'new' => '-7.4730000'], 'longitude' => ['old' => '112.4338000', 'new' => '112.4340000']],
        ]);
        Visit::factory()->finished()->create(['user_id' => $this->asm->id, 'outlet_id' => $this->unmapped->id, 'check_in_latitude' => -7.48, 'check_in_longitude' => 112.44, 'check_in_accuracy' => 12.4, 'check_in_at' => Carbon::parse('2026-11-18 09:00', self::TZ)->utc()]);
        Visit::factory()->cancelled()->create(['user_id' => $this->asm->id, 'outlet_id' => $this->unmapped->id, 'check_in_latitude' => -7.1, 'check_in_longitude' => 112.1]);

        $json = $this->actingAs($this->asm)->getJson(route('asm.tagging-map.outlets'))->assertOk()->json('data');
        $byName = collect($json)->keyBy('name');

        $this->assertSame(['Toko Makmur Jaya', 'Toko Tanpa Titik'], $byName->keys()->all());

        $m = $byName['Toko Makmur Jaya'];
        $this->assertTrue($m['pending']);
        $this->assertSame(['lat' => -7.473, 'lng' => 112.434, 'submitted_at' => '20 Nov 2026'], $m['pending_location']);
        $this->assertNull($m['last_visit_location']);
        $this->assertNull($m['url']);

        $u = $byName['Toko Tanpa Titik'];
        $this->assertFalse($u['pending']);
        $this->assertNull($u['pending_location']);
        $this->assertSame(['lat' => -7.48, 'lng' => 112.44, 'accuracy' => 12, 'date' => '18 Nov 2026'], $u['last_visit_location']);

        // Filter area di luar milik ASM diabaikan; filter status bekerja.
        $this->actingAs($this->asm)->getJson(route('asm.tagging-map.outlets', ['status' => 'roo']))->assertJsonCount(0, 'data');
        unset($pending);
    }

    public function test_request_creates_pending_change_without_moving_outlet(): void
    {
        $this->request($this->unmapped)
            ->assertOk()
            ->assertJsonPath('message', 'Lokasi Toko Tanpa Titik diajukan. Menunggu persetujuan Master.')
            ->assertJsonPath('data.pending', true)
            ->assertJsonPath('data.pending_location.lat', -7.4801234)
            ->assertJsonPath('data.latitude', null);

        $request = OutletChangeRequest::sole();
        $this->assertSame(RequestStatus::Pending, $request->status);
        $this->assertSame(['latitude', 'longitude'], array_keys($request->changes));
        $this->assertSame('-7.4801234', $request->changes['latitude']['new']);
        $this->assertSame('Toko pindah ke seberang jalan', $request->reason);
        $this->assertNull($this->unmapped->refresh()->latitude);

        // Pengajuan kedua saat pending ditolak.
        $this->request($this->unmapped, ['latitude' => -7.49])->assertStatus(422)->assertJsonValidationErrors('outlet_id');
        $this->assertSame(1, OutletChangeRequest::count());

        // Validasi input.
        $this->request($this->mapped, ['latitude' => 'abc', 'reason' => str_repeat('a', 301)])->assertStatus(422)->assertJsonValidationErrors(['latitude', 'reason']);
    }

    public function test_outlet_outside_area_is_404_and_other_roles_403(): void
    {
        $foreign = Outlet::factory()->create(['area_id' => Area::factory()->create()->id]);
        $inactive = Outlet::factory()->inactive()->create(['area_id' => $this->kota->id]);

        $this->request($foreign)->assertNotFound();
        $this->request($inactive)->assertNotFound();

        foreach ([User::factory()->master()->create(), User::factory()->create(), User::factory()->logistik()->create()] as $user) {
            $this->actingAs($user)->get(route('asm.tagging-map.index'))->assertForbidden();
            $this->actingAs($user)->getJson(route('asm.tagging-map.outlets'))->assertForbidden();
            $this->request($this->unmapped, [], $user)->assertForbidden();
        }
        $this->assertSame(0, OutletChangeRequest::count());
    }

    public function test_master_approval_moves_outlet_and_rejection_note_shows_for_seven_days(): void
    {
        $master = User::factory()->master()->create();

        $this->request($this->mapped)->assertOk();
        $id = OutletChangeRequest::sole()->id;
        $this->actingAs($master)->post(route('master.approvals.approve', ['outlet_change', $id]))->assertRedirect();

        $this->mapped->refresh();
        $this->assertEqualsWithDelta(-7.4801234, (float) $this->mapped->latitude, 0.0000001);
        $this->assertEqualsWithDelta(112.4405678, (float) $this->mapped->longitude, 0.0000001);
        $this->assertSame($master->id, $this->mapped->location_updated_by);

        $item = collect($this->actingAs($this->asm)->getJson(route('asm.tagging-map.outlets'))->json('data'))->firstWhere('id', $this->mapped->id);
        $this->assertSame(-7.4801234, $item['latitude']);
        $this->assertFalse($item['pending']);

        // Ditolak: catatan tampil 7 hari.
        $this->request($this->unmapped)->assertOk();
        $rejectId = OutletChangeRequest::query()->pending()->sole()->id;
        $this->actingAs($master)->post(route('master.approvals.reject', ['outlet_change', $rejectId]), ['note' => 'Titik terlalu jauh dari alamat.'])->assertRedirect();
        $this->assertNull($this->unmapped->refresh()->latitude);

        $note = fn () => collect($this->actingAs($this->asm)->getJson(route('asm.tagging-map.outlets'))->json('data'))->firstWhere('id', $this->unmapped->id)['rejected_note'];
        $this->assertSame('Titik terlalu jauh dari alamat.', $note());

        Carbon::setTestNow(Carbon::parse('2026-11-28 10:00:00', self::TZ));
        $this->assertNull($note());
    }
}
