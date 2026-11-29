<?php

namespace Tests\Feature\Asm;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SalesLeaveApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;

    private User $sales;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->area = Area::factory()->create(['name' => 'Kota Mojokerto']);

        $this->asm = User::factory()->create([
            'role' => User::ROLE_ASM,
            'area_id' => $this->area->id,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        // Buat rotasi aktif hari ini
        AsmAreaRotation::factory()->create([
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'start_date' => now()->subDays(5),
            'end_date' => null,
        ]);

        $this->sales = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        Storage::fake('private');
    }

    // =========================================================================
    // AUTHORIZATION
    // =========================================================================

    public function test_non_asm_cannot_access_sales_leave_approval(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Pending,
        ]);

        $master = User::factory()->create(['role' => User::ROLE_MASTER]);

        $this->actingAs($master)
            ->get(route('asm.pengajuan-sales.show', $leave))
            ->assertForbidden();
    }

    public function test_asm_can_see_sales_leave_in_their_area(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Pending,
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.pengajuan-sales.show', $leave));

        $response->assertOk()
            ->assertSee('Detail Pengajuan Sales')
            ->assertSee($this->sales->name);
    }

    public function test_asm_cannot_see_sales_leave_from_other_area(): void
    {
        $otherArea = Area::factory()->create();
        $otherAsm = User::factory()->create([
            'role' => User::ROLE_ASM,
            'area_id' => $otherArea->id,
        ]);
        $otherSales = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $otherAsm->id,  // Valid ASM ID
            'area_id' => $otherArea->id,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        $leave = LeaveRequest::factory()->create([
            'user_id' => $otherSales->id,
            'status' => LeaveStatus::Pending,
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.pengajuan-sales.show', $leave))
            ->assertNotFound();
    }

    public function test_asm_cannot_process_asm_leave(): void
    {
        $otherAsm = User::factory()->create(['role' => User::ROLE_ASM]);
        $leave = LeaveRequest::factory()->create([
            'user_id' => $otherAsm->id,
            'status' => LeaveStatus::Pending,
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.pengajuan-sales.show', $leave))
            ->assertNotFound();
    }

    // =========================================================================
    // APPROVAL INBOX
    // =========================================================================

    public function test_sales_leave_appears_in_asm_approval_inbox(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Pending,
            'type' => LeaveType::Cuti,
            'start_date' => now()->addDays(1),
            'end_date' => now()->addDays(3),
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.approval.index'));

        $response->assertOk()
            ->assertSee('Cuti/Sakit/Izin Sales')
            ->assertSee($this->sales->name);
    }

    public function test_sales_leave_from_other_area_does_not_appear_in_inbox(): void
    {
        $otherArea = Area::factory()->create();
        $otherAsm = User::factory()->create(['role' => User::ROLE_ASM, 'area_id' => $otherArea->id]);
        $otherSales = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $otherAsm->id,
            'area_id' => $otherArea->id,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        LeaveRequest::factory()->create([
            'user_id' => $otherSales->id,
            'status' => LeaveStatus::Pending,
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.approval.index'));

        $response->assertOk()
            ->assertDontSee($otherSales->name);
    }

    // =========================================================================
    // APPROVE
    // =========================================================================

    public function test_asm_can_approve_sales_leave(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Pending,
            'start_date' => now()->addDays(1),
            'end_date' => now()->addDays(3),
        ]);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan-sales.approve', $leave));

        $response->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('leave_requests', [
            'id' => $leave->id,
            'status' => LeaveStatus::Approved->value,
            'approver_id' => $this->asm->id,
        ]);
    }

    public function test_cannot_approve_already_decided_leave(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Approved,
            'approver_id' => $this->asm->id,
            'decided_at' => now(),
        ]);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan-sales.approve', $leave));

        $response->assertRedirect()
            ->assertSessionHasErrors('status');
    }

    public function test_cannot_approve_cancelled_leave(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Cancelled,
            'cancelled_at' => now(),
        ]);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan-sales.approve', $leave));

        $response->assertRedirect()
            ->assertSessionHasErrors();
    }

    public function test_cannot_approve_overlapping_leave(): void
    {
        // Pengajuan pertama sudah disetujui
        LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Approved,
            'start_date' => now()->addDays(1),
            'end_date' => now()->addDays(3),
        ]);

        // Pengajuan kedua tumpang tindih
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Pending,
            'start_date' => now()->addDays(2),
            'end_date' => now()->addDays(4),
        ]);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan-sales.approve', $leave));

        $response->assertRedirect()
            ->assertSessionHasErrors('dates');

        $this->assertDatabaseHas('leave_requests', [
            'id' => $leave->id,
            'status' => LeaveStatus::Pending->value,
        ]);
    }

    // =========================================================================
    // REJECT
    // =========================================================================

    public function test_asm_can_reject_sales_leave_with_note(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Pending,
        ]);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan-sales.reject', $leave), [
                'note' => 'Jadwal tidak cocok dengan target kunjungan.',
            ]);

        $response->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('leave_requests', [
            'id' => $leave->id,
            'status' => LeaveStatus::Rejected->value,
            'approver_id' => $this->asm->id,
            'rejection_note' => 'Jadwal tidak cocok dengan target kunjungan.',
        ]);
    }

    public function test_reject_requires_note(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Pending,
        ]);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan-sales.reject', $leave), [
                'note' => '',
            ]);

        $response->assertRedirect()
            ->assertSessionHasErrors('note');
    }

    public function test_reject_note_max_500_chars(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Pending,
        ]);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan-sales.reject', $leave), [
                'note' => str_repeat('a', 501),
            ]);

        $response->assertRedirect()
            ->assertSessionHasErrors('note');
    }

    // =========================================================================
    // REDIRECT AFTER DECISION
    // =========================================================================

    public function test_redirects_to_inbox_when_from_approval(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Pending,
        ]);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan-sales.approve', ['leave' => $leave, 'from' => 'approval']));

        $response->assertRedirect(route('asm.approval.index'));
    }

    public function test_redirects_to_detail_when_not_from_approval(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Pending,
        ]);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan-sales.approve', $leave));

        $response->assertRedirect(route('asm.pengajuan-sales.show', $leave));
    }

    // =========================================================================
    // ATTENDANCE INTEGRATION
    // =========================================================================

    public function test_approved_leave_affects_attendance_status(): void
    {
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Pending,
            'type' => LeaveType::Cuti,
            'start_date' => now()->addDays(1)->startOfDay(),
            'end_date' => now()->addDays(1)->endOfDay(),
        ]);

        $this->actingAs($this->asm)
            ->post(route('asm.pengajuan-sales.approve', $leave));

        // Verifikasi di service attendance
        $date = now()->addDays(1)->toDateString();
        $status = app(\App\Services\AttendanceStatusService::class)->statusFor($this->sales, $date);

        $this->assertEquals(\App\Enums\AttendanceStatus::Cuti, $status);
    }

    public function test_pending_leave_does_not_affect_attendance(): void
    {
        LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Pending,
            'type' => LeaveType::Cuti,
            'start_date' => now()->addDays(1)->startOfDay(),
            'end_date' => now()->addDays(1)->endOfDay(),
        ]);

        $date = now()->addDays(1)->toDateString();
        $status = app(\App\Services\AttendanceStatusService::class)->statusFor($this->sales, $date);

        $this->assertNotEquals(\App\Enums\AttendanceStatus::Cuti, $status);
    }

    public function test_cancelled_leave_does_not_affect_attendance(): void
    {
        LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Cancelled,
            'type' => LeaveType::Cuti,
            'start_date' => now()->addDays(1)->startOfDay(),
            'end_date' => now()->addDays(1)->endOfDay(),
            'cancelled_at' => now(),
        ]);

        $date = now()->addDays(1)->toDateString();
        $status = app(\App\Services\AttendanceStatusService::class)->statusFor($this->sales, $date);

        $this->assertNotEquals(\App\Enums\AttendanceStatus::Cuti, $status);
    }

    public function test_rejected_leave_does_not_affect_attendance(): void
    {
        LeaveRequest::factory()->create([
            'user_id' => $this->sales->id,
            'status' => LeaveStatus::Rejected,
            'type' => LeaveType::Cuti,
            'start_date' => now()->addDays(1)->startOfDay(),
            'end_date' => now()->addDays(1)->endOfDay(),
            'approver_id' => $this->asm->id,
            'decided_at' => now(),
        ]);

        $date = now()->addDays(1)->toDateString();
        $status = app(\App\Services\AttendanceStatusService::class)->statusFor($this->sales, $date);

        $this->assertNotEquals(\App\Enums\AttendanceStatus::Cuti, $status);
    }
}
