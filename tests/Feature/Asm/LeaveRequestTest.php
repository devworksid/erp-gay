<?php

namespace Tests\Feature\Asm;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeaveRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        
        $this->asm = User::factory()->asm()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // =========================================================================
    // Authorization
    // =========================================================================

    public function test_non_asm_cannot_access_pengajuan(): void
    {
        $sales = User::factory()->create(['role' => 'sales']);

        $this->actingAs($sales)->get(route('asm.pengajuan.index'))->assertForbidden();
        $this->actingAs($sales)->get(route('asm.pengajuan.create'))->assertForbidden();
        $this->actingAs($sales)->post(route('asm.pengajuan.store'), [])->assertForbidden();
    }

    public function test_asm_can_access_pengajuan_pages(): void
    {
        $this->actingAs($this->asm)->get(route('asm.pengajuan.index'))->assertOk();
        $this->actingAs($this->asm)->get(route('asm.pengajuan.create'))->assertOk();
    }

    // =========================================================================
    // Buat pengajuan cuti
    // =========================================================================

    public function test_asm_can_create_cuti_request(): void
    {
        Storage::fake('private');

        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.store'), [
            'type' => 'cuti',
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
            'reason' => 'Liburan keluarga',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('leave_requests', [
            'user_id' => $this->asm->id,
            'type' => 'cuti',
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
            'reason' => 'Liburan keluarga',
            'status' => 'pending',
        ]);
    }

    // =========================================================================
    // Buat pengajuan sakit dengan lampiran
    // =========================================================================

    public function test_sakit_requires_attachment(): void
    {
        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.store'), [
            'type' => 'sakit',
            'start_date' => '2026-11-18', // 2 hari lalu, boleh untuk sakit
            'end_date' => '2026-11-19',
            'reason' => 'Demam tinggi',
        ]);

        $response->assertSessionHasErrors('attachment');
    }

    public function test_asm_can_create_sakit_request_with_attachment(): void
    {
        Storage::fake('private');
        $file = UploadedFile::fake()->image('surat-dokter.jpg');

        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.store'), [
            'type' => 'sakit',
            'start_date' => '2026-11-18', // 2 hari lalu
            'end_date' => '2026-11-19',
            'reason' => 'Demam tinggi',
            'attachment' => $file,
        ]);

        $response->assertRedirect();
        $leave = LeaveRequest::where('user_id', $this->asm->id)->first();
        $this->assertNotNull($leave);
        $this->assertEquals('sakit', $leave->type->value);
        $this->assertNotNull($leave->attachment_path);
        Storage::disk('private')->assertExists($leave->attachment_path);
    }

    // =========================================================================
    // Validasi tanggal
    // =========================================================================

    public function test_cuti_cannot_be_in_past(): void
    {
        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.store'), [
            'type' => 'cuti',
            'start_date' => '2026-11-19', // kemarin
            'end_date' => '2026-11-19',
            'reason' => 'Test',
        ]);

        $response->assertSessionHasErrors('start_date');
    }

    public function test_sakit_can_be_up_to_3_days_ago(): void
    {
        Storage::fake('private');
        
        // 3 hari lalu: boleh
        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.store'), [
            'type' => 'sakit',
            'start_date' => '2026-11-17', // 3 hari lalu
            'end_date' => '2026-11-17',
            'reason' => 'Sakit',
            'attachment' => UploadedFile::fake()->image('surat.jpg'),
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('leave_requests', ['start_date' => '2026-11-17']);
    }

    public function test_sakit_cannot_be_more_than_3_days_ago(): void
    {
        Storage::fake('private');
        
        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.store'), [
            'type' => 'sakit',
            'start_date' => '2026-11-16', // 4 hari lalu
            'end_date' => '2026-11-16',
            'reason' => 'Sakit',
            'attachment' => UploadedFile::fake()->image('surat.jpg'),
        ]);

        $response->assertSessionHasErrors('start_date');
    }

    public function test_end_date_must_be_after_or_equal_start_date(): void
    {
        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.store'), [
            'type' => 'cuti',
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-24', // sebelum start
            'reason' => 'Test',
        ]);

        $response->assertSessionHasErrors('end_date');
    }

    // =========================================================================
    // Validasi tumpang tindih
    // =========================================================================

    public function test_cannot_create_overlapping_pending_request(): void
    {
        LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
            'status' => LeaveStatus::Pending,
        ]);

        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.store'), [
            'type' => 'cuti',
            'start_date' => '2026-11-26', // tumpang tindih
            'end_date' => '2026-11-28',
            'reason' => 'Test',
        ]);

        $response->assertSessionHasErrors('start_date');
    }

    public function test_cannot_create_overlapping_approved_request(): void
    {
        LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
            'status' => LeaveStatus::Approved,
        ]);

        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.store'), [
            'type' => 'cuti',
            'start_date' => '2026-11-26',
            'end_date' => '2026-11-28',
            'reason' => 'Test',
        ]);

        $response->assertSessionHasErrors('start_date');
    }

    public function test_can_create_after_rejected_request(): void
    {
        LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
            'status' => LeaveStatus::Rejected,
        ]);

        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.store'), [
            'type' => 'cuti',
            'start_date' => '2026-11-26',
            'end_date' => '2026-11-28',
            'reason' => 'Test ulang',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('leave_requests', [
            'user_id' => $this->asm->id,
            'start_date' => '2026-11-26',
            'status' => 'pending',
        ]);
    }

    public function test_can_create_after_cancelled_request(): void
    {
        LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
            'status' => LeaveStatus::Cancelled,
        ]);

        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.store'), [
            'type' => 'cuti',
            'start_date' => '2026-11-26',
            'end_date' => '2026-11-28',
            'reason' => 'Test ulang',
        ]);

        $response->assertRedirect();
    }

    // =========================================================================
    // Detail dan batalkan
    // =========================================================================

    public function test_asm_can_view_own_leave_detail(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.pengajuan.show', $leave));

        $response->assertOk()
            ->assertSee('Detail Pengajuan')
            ->assertSee('Cuti');
    }

    public function test_asm_cannot_view_other_user_leave(): void
    {
        $otherAsm = User::factory()->asm()->create();
        $leave = LeaveRequest::factory()->create([
            'user_id' => $otherAsm->id,
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.pengajuan.show', $leave));

        $response->assertNotFound();
    }

    public function test_asm_can_cancel_pending_leave(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
            'status' => LeaveStatus::Pending,
        ]);

        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.cancel', $leave));

        $response->assertRedirect(route('asm.pengajuan.index'));
        $this->assertDatabaseHas('leave_requests', [
            'id' => $leave->id,
            'status' => 'cancelled',
        ]);
        $this->assertNotNull($leave->fresh()->cancelled_at);
    }

    public function test_cannot_cancel_approved_leave(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'status' => LeaveStatus::Approved,
        ]);

        $response = $this->actingAs($this->asm)->post(route('asm.pengajuan.cancel', $leave));

        $response->assertRedirect(route('asm.pengajuan.show', $leave))
            ->assertSessionHas('error');
        $this->assertEquals('approved', $leave->fresh()->status->value);
    }

    // =========================================================================
    // Integrasi dengan Approval Master
    // =========================================================================

    public function test_pending_leave_appears_in_master_approval(): void
    {
        $master = User::factory()->master()->create();
        $area = Area::factory()->create();
        
        // Set area ASM via rotasi
        AsmAreaRotation::factory()->create([
            'asm_id' => $this->asm->id,
            'area_id' => $area->id,
            'start_date' => '2026-11-01',
            'end_date' => null,
        ]);

        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
            'status' => LeaveStatus::Pending,
        ]);

        $response = $this->actingAs($master)->get(route('master.approvals.index'));

        $response->assertOk();
        // Cek bahwa ada item dengan type asm_leave
        $items = $response->viewData('items');
        $asmLeaveItems = $items->filter(fn ($item) => $item->type === 'asm_leave');
        $this->assertTrue($asmLeaveItems->isNotEmpty());
    }

    public function test_master_can_approve_asm_leave(): void
    {
        $master = User::factory()->master()->create();
        
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
            'status' => LeaveStatus::Pending,
        ]);

        $response = $this->actingAs($master)->post(
            route('master.approvals.approve', ['type' => 'asm_leave', 'id' => $leave->id])
        );

        $response->assertRedirect();
        $this->assertDatabaseHas('leave_requests', [
            'id' => $leave->id,
            'status' => 'approved',
            'approver_id' => $master->id,
        ]);
        $this->assertNotNull($leave->fresh()->decided_at);
    }

    public function test_master_can_reject_asm_leave(): void
    {
        $master = User::factory()->master()->create();
        
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
            'status' => LeaveStatus::Pending,
        ]);

        $response = $this->actingAs($master)->post(
            route('master.approvals.reject', ['type' => 'asm_leave', 'id' => $leave->id]),
            ['note' => 'Jadwal tidak memungkinkan']
        );

        $response->assertRedirect();
        $this->assertDatabaseHas('leave_requests', [
            'id' => $leave->id,
            'status' => 'rejected',
            'rejection_note' => 'Jadwal tidak memungkinkan',
            'approver_id' => $master->id,
        ]);
    }

    // =========================================================================
    // Integrasi dengan AttendanceStatusService
    // =========================================================================

    public function test_approved_leave_affects_attendance_status(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-20', // hari ini
            'end_date' => '2026-11-20',
            'status' => LeaveStatus::Approved,
        ]);

        $status = app(\App\Services\AttendanceStatusService::class)->statusFor($this->asm, '2026-11-20');

        $this->assertEquals('cuti', $status->value);
    }

    public function test_pending_leave_does_not_affect_attendance(): void
    {
        LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-20',
            'end_date' => '2026-11-20',
            'status' => LeaveStatus::Pending,
        ]);

        $status = app(\App\Services\AttendanceStatusService::class)->statusFor($this->asm, '2026-11-20');

        $this->assertNotEquals('cuti', $status->value);
    }

    public function test_cancelled_leave_does_not_affect_attendance(): void
    {
        LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-20',
            'end_date' => '2026-11-20',
            'status' => LeaveStatus::Cancelled,
        ]);

        $status = app(\App\Services\AttendanceStatusService::class)->statusFor($this->asm, '2026-11-20');

        $this->assertNotEquals('cuti', $status->value);
    }

    public function test_rejected_leave_does_not_affect_attendance(): void
    {
        LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-11-20',
            'end_date' => '2026-11-20',
            'status' => LeaveStatus::Rejected,
        ]);

        $status = app(\App\Services\AttendanceStatusService::class)->statusFor($this->asm, '2026-11-20');

        $this->assertNotEquals('cuti', $status->value);
    }
}
