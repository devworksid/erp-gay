<?php

namespace Tests\Feature\Asm;

use App\Models\Attendance;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->asm = User::factory()->asm()->create();
        $this->sales = User::factory()->create(['area_id' => $this->asm->area_id, 'role' => 'sales', 'asm_id' => $this->asm->id]);
    }

    // =========================================================================
    // Akses & Authorization
    // =========================================================================

    public function test_non_asm_cannot_access_attendance_page(): void
    {
        $sales = User::factory()->create(['role' => 'sales']);

        $this->actingAs($sales)->get(route('asm.absensi.index'))->assertForbidden();
    }

    public function test_asm_can_access_attendance_page(): void
    {
        $this->actingAs($this->asm)->get(route('asm.absensi.index'))->assertOk();
    }

    public function test_asm_without_area_sees_warning(): void
    {
        $asmNoArea = User::factory()->asm()->create(['area_id' => null]);

        $this->actingAs($asmNoArea)
            ->get(route('asm.absensi.index'))
            ->assertOk()
            ->assertSee('Anda belum ditugaskan ke area mana pun');
    }

    // =========================================================================
    // Absen Masuk
    // =========================================================================

    public function test_asm_can_check_in_on_time(): void
    {
        Storage::fake('public');

        // Set jam masuk 08:00, toleransi 0
        app(SettingService::class)->setMany([
            'attendance_start_time' => '08:00',
            'attendance_late_tolerance' => '0',
        ]);

        // Simulasi absen pukul 07:59:45 (masih tepat waktu karena dibulatkan ke 07:59)
        $this->travelTo(today()->setTime(7, 59, 45));

        $photo = UploadedFile::fake()->image('selfie.jpg');

        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => $photo,
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->asm->id,
            'date' => today()->toDateString(),
            'check_in_status' => 'tepat_waktu',
            'late_minutes' => 0,
        ]);

        Storage::disk('public')->assertExists(
            Attendance::where('user_id', $this->asm->id)->first()->check_in_photo_path
        );
    }

    public function test_check_in_at_exact_start_time_is_on_time(): void
    {
        Storage::fake('public');

        app(SettingService::class)->setMany([
            'attendance_start_time' => '08:00',
            'attendance_late_tolerance' => '0',
        ]);

        // Tepat 08:00:59 masih dianggap 08:00 (detik diabaikan)
        $this->travelTo(today()->setTime(8, 0, 59));

        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'));

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->asm->id,
            'check_in_status' => 'tepat_waktu',
            'late_minutes' => 0,
        ]);
    }

    public function test_check_in_one_minute_late_is_late(): void
    {
        Storage::fake('public');

        app(SettingService::class)->setMany([
            'attendance_start_time' => '08:00',
            'attendance_late_tolerance' => '0',
        ]);

        // 08:01:00 sudah terlambat 1 menit
        $this->travelTo(today()->setTime(8, 1, 0));

        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'))
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'terlambat 1 menit'));

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->asm->id,
            'check_in_status' => 'terlambat',
            'late_minutes' => 1,
        ]);
    }

    public function test_check_in_with_tolerance_at_deadline_is_on_time(): void
    {
        Storage::fake('public');

        app(SettingService::class)->setMany([
            'attendance_start_time' => '08:00',
            'attendance_late_tolerance' => '10',
        ]);

        // Toleransi 10 menit: 08:10 masih tepat waktu
        $this->travelTo(today()->setTime(8, 10, 0));

        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'));

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->asm->id,
            'check_in_status' => 'tepat_waktu',
            'late_minutes' => 0,
        ]);
    }

    public function test_check_in_with_tolerance_one_minute_after_deadline_is_late(): void
    {
        Storage::fake('public');

        app(SettingService::class)->setMany([
            'attendance_start_time' => '08:00',
            'attendance_late_tolerance' => '10',
        ]);

        // Toleransi 10 menit: 08:11 terlambat 11 menit (dari 08:00, bukan dari 08:10)
        $this->travelTo(today()->setTime(8, 11, 0));

        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'));

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->asm->id,
            'check_in_status' => 'terlambat',
            'late_minutes' => 11,
        ]);
    }

    public function test_cannot_check_in_twice_on_same_day(): void
    {
        Storage::fake('public');

        // Absen pertama
        $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ])->assertRedirect();

        // Absen kedua ditolak
        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie2.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'))
            ->assertSessionHas('error', 'Anda sudah absen masuk hari ini.');
    }

    public function test_check_in_requires_photo(): void
    {
        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertSessionHasErrors('photo');
    }

    public function test_check_in_requires_location(): void
    {
        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
        ]);

        $response->assertSessionHasErrors(['latitude', 'longitude']);
    }

    // =========================================================================
    // Absen Pulang
    // =========================================================================

    public function test_asm_can_check_out_after_check_in(): void
    {
        Storage::fake('public');

        // Absen masuk dulu
        $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('in.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        // Kemudian absen pulang
        $response = $this->actingAs($this->asm)->post(route('asm.absensi.pulang'), [
            'photo' => UploadedFile::fake()->image('out.jpg'),
            'latitude' => -6.200100,
            'longitude' => 106.816766,
        ]);

        $response->assertRedirect(route('asm.absensi.index'))
            ->assertSessionHas('success');

        $attendance = Attendance::where('user_id', $this->asm->id)->first();

        $this->assertNotNull($attendance->check_out_at);
        $this->assertNotNull($attendance->check_out_photo_path);
        Storage::disk('public')->assertExists($attendance->check_out_photo_path);
    }

    public function test_cannot_check_out_before_check_in(): void
    {
        Storage::fake('public');

        $response = $this->actingAs($this->asm)->post(route('asm.absensi.pulang'), [
            'photo' => UploadedFile::fake()->image('out.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'))
            ->assertSessionHas('error', 'Anda belum absen masuk hari ini.');
    }

    public function test_cannot_check_out_twice(): void
    {
        Storage::fake('public');

        // Absen masuk
        $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('in.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        // Absen pulang pertama
        $this->actingAs($this->asm)->post(route('asm.absensi.pulang'), [
            'photo' => UploadedFile::fake()->image('out1.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ])->assertRedirect();

        // Absen pulang kedua ditolak
        $response = $this->actingAs($this->asm)->post(route('asm.absensi.pulang'), [
            'photo' => UploadedFile::fake()->image('out2.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'))
            ->assertSessionHas('error', 'Anda sudah absen pulang hari ini.');
    }

    // =========================================================================
    // Status tidak berubah saat pengaturan diubah
    // =========================================================================

    public function test_changing_settings_does_not_affect_existing_attendance(): void
    {
        Storage::fake('public');

        // Set jam masuk 08:00, toleransi 0
        app(SettingService::class)->setMany([
            'attendance_start_time' => '08:00',
            'attendance_late_tolerance' => '0',
        ]);

        // Absen terlambat 10 menit
        $this->travelTo(today()->setTime(8, 10, 0));

        $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $attendance = Attendance::where('user_id', $this->asm->id)->first();
        $this->assertEquals('terlambat', $attendance->check_in_status);
        $this->assertEquals(10, $attendance->late_minutes);

        // Ubah pengaturan: toleransi jadi 15 menit (08:10 seharusnya tepat waktu)
        app(SettingService::class)->setMany([
            'attendance_late_tolerance' => '15',
        ]);

        // Refresh dari database
        $attendance->refresh();

        // Status TIDAK berubah (tetap terlambat 10 menit)
        $this->assertEquals('terlambat', $attendance->check_in_status);
        $this->assertEquals(10, $attendance->late_minutes);
    }

    // =========================================================================
    // Rekap Sales di area ASM
    // =========================================================================

    public function test_asm_can_see_sales_in_their_area(): void
    {
        Storage::fake('public');

        // Sales absen masuk
        $this->travelTo(today()->setTime(8, 0, 0));

        Attendance::factory()->create([
            'user_id' => $this->sales->id,
            'date' => today(),
            'area_id' => $this->sales->area_id,
            'check_in_at' => now(),
            'check_in_status' => 'tepat_waktu',
            'late_minutes' => 0,
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.index'));

        $response->assertOk()
            ->assertSee($this->sales->name)
            ->assertSee('Tepat Waktu');
    }

    public function test_sales_without_check_in_still_shown_as_belum_absen(): void
    {
        $response = $this->actingAs($this->asm)->get(route('asm.absensi.index'));

        $response->assertOk()
            ->assertSee($this->sales->name)
            ->assertSee('Belum Absen');
    }

    public function test_asm_cannot_see_sales_from_other_area(): void
    {
        $otherSales = User::factory()->create(['role' => 'sales']); // Area berbeda

        Attendance::factory()->create([
            'user_id' => $otherSales->id,
            'date' => today(),
            'check_in_at' => now(),
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.index'));

        $response->assertOk()
            ->assertDontSee($otherSales->name);
    }

    public function test_asm_can_view_own_attendance_detail(): void
    {
        Storage::fake('public');

        $attendance = Attendance::factory()->create([
            'user_id' => $this->asm->id,
            'date' => today(),
            'check_in_at' => now(),
            'check_in_status' => 'tepat_waktu',
            'late_minutes' => 0,
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.show', $attendance));

        $response->assertOk()
            ->assertSee($this->asm->name)
            ->assertSee('Tepat Waktu');
    }

    public function test_asm_can_view_sales_attendance_in_their_area(): void
    {
        $attendance = Attendance::factory()->create([
            'user_id' => $this->sales->id,
            'date' => today(),
            'check_in_at' => now(),
            'check_in_status' => 'terlambat',
            'late_minutes' => 5,
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.show', $attendance));

        $response->assertOk()
            ->assertSee($this->sales->name)
            ->assertSee('Terlambat');
    }

    public function test_asm_cannot_view_sales_attendance_from_other_area(): void
    {
        $otherSales = User::factory()->create(['role' => 'sales']); // Area berbeda

        $attendance = Attendance::factory()->create([
            'user_id' => $otherSales->id,
            'date' => today(),
            'check_in_at' => now(),
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.show', $attendance));

        $response->assertNotFound();
    }

    // =========================================================================
    // Filter
    // =========================================================================

    public function test_can_filter_by_date(): void
    {
        $yesterday = today()->subDay();

        Attendance::factory()->create([
            'user_id' => $this->sales->id,
            'date' => $yesterday,
            'check_in_at' => $yesterday->setTime(8, 0),
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.index', [
            'tanggal' => $yesterday->toDateString(),
        ]));

        $response->assertOk()
            ->assertSee($this->sales->name);
    }

    public function test_can_filter_by_sales(): void
    {
        $sales2 = User::factory()->create(['area_id' => $this->asm->area_id, 'role' => 'sales', 'asm_id' => $this->asm->id]);

        Attendance::factory()->create([
            'user_id' => $this->sales->id,
            'date' => today(),
            'check_in_at' => now(),
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.index', [
            'sales' => $this->sales->id,
        ]));

        $response->assertOk()
            ->assertSee($this->sales->name)
            ->assertDontSee($sales2->name);
    }

    public function test_can_filter_by_status_terlambat(): void
    {
        Attendance::factory()->create([
            'user_id' => $this->sales->id,
            'date' => today(),
            'check_in_at' => now(),
            'check_in_status' => 'terlambat',
            'late_minutes' => 10,
        ]);

        $sales2 = User::factory()->create(['area_id' => $this->asm->area_id, 'role' => 'sales', 'asm_id' => $this->asm->id]);

        Attendance::factory()->create([
            'user_id' => $sales2->id,
            'date' => today(),
            'check_in_at' => now(),
            'check_in_status' => 'tepat_waktu',
            'late_minutes' => 0,
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.index', [
            'status' => 'terlambat',
        ]));

        $response->assertOk()
            ->assertSee($this->sales->name)
            ->assertDontSee($sales2->name);
    }

    // =========================================================================
    // Master tidak bisa ubah pengaturan dari role lain
    // =========================================================================

    public function test_only_master_can_change_attendance_settings(): void
    {
        $master = User::factory()->master()->create();

        $response = $this->actingAs($master)->patch(route('master.profile.attendance-settings'), [
            'attendance_start_time' => '09:00',
            'attendance_late_tolerance' => 15,
        ]);

        $response->assertRedirect(route('master.profile.edit'))
            ->assertSessionHas('success');

        $this->assertEquals('09:00', app(SettingService::class)->get('attendance_start_time'));
        $this->assertEquals('15', app(SettingService::class)->get('attendance_late_tolerance'));
    }
}
