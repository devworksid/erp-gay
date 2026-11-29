<?php

namespace App\Http\Controllers\Asm;

use App\Approvals\Handlers\SalesLeaveApprovalHandler;
use App\Enums\LeaveStatus;
use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\AsmScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ASM menyetujui/menolak pengajuan cuti/sakit/izin dari Sales di areanya.
 */
class SalesLeaveApprovalController extends Controller
{
    /**
     * Detail pengajuan Sales (hanya Sales di area ASM).
     */
    public function show(Request $request, LeaveRequest $leave): View
    {
        $user = $request->user();
        $scope = AsmScope::for($user);

        // Pastikan pengajuan milik Sales di area ASM
        $this->authorize($leave, $scope);

        // Load data handler
        $handler = new SalesLeaveApprovalHandler($user);
        $data = $handler->detailData($leave);

        return view('asm.sales-leave-approval.show', [
            'leave' => $leave,
            'workDays' => $data['workDays'],
            'totalDays' => $data['days'],
            'attachmentPath' => $data['attachmentPath'],
            'recentLeaves' => $data['recentLeaves'],
            'totalDaysThisYear' => $data['totalDaysThisYear'],
        ]);
    }

    /**
     * Setujui pengajuan Sales.
     */
    public function approve(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $user = $request->user();
        $scope = AsmScope::for($user);

        // Pastikan pengajuan milik Sales di area ASM
        $this->authorize($leave, $scope);

        try {
            DB::transaction(function () use ($leave, $user) {
                // Lock untuk mencegah double processing
                $leave = LeaveRequest::query()
                    ->where('id', $leave->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Hanya status menunggu yang bisa diproses
                if ($leave->status !== LeaveStatus::Pending) {
                    throw ValidationException::withMessages([
                        'status' => 'Pengajuan ini sudah diproses.',
                    ]);
                }

                // Cek tumpang tindih dengan pengajuan disetujui lain
                $overlap = LeaveRequest::query()
                    ->where('user_id', $leave->user_id)
                    ->where('id', '!=', $leave->id)
                    ->where('status', LeaveStatus::Approved)
                    ->overlapping($leave->start_date, $leave->end_date)
                    ->exists();

                if ($overlap) {
                    throw ValidationException::withMessages([
                        'dates' => 'Pengajuan tumpang tindih dengan pengajuan lain yang sudah disetujui.',
                    ]);
                }

                // Setujui
                $leave->forceFill([
                    'status' => LeaveStatus::Approved,
                    'approver_id' => $user->id,
                    'decided_at' => now(),
                    'rejection_note' => null,
                ])->save();
            });

            $redirectUrl = $this->redirectAfterDecision($request);

            return redirect($redirectUrl)
                ->with('success', 'Pengajuan berhasil disetujui.');
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }
    }

    /**
     * Tolak pengajuan Sales.
     */
    public function reject(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $user = $request->user();
        $scope = AsmScope::for($user);

        // Pastikan pengajuan milik Sales di area ASM
        $this->authorize($leave, $scope);

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ], [
            'note.required' => 'Catatan penolakan wajib diisi.',
            'note.max' => 'Catatan penolakan maksimal 500 karakter.',
        ]);

        try {
            DB::transaction(function () use ($leave, $user, $validated) {
                // Lock untuk mencegah double processing
                $leave = LeaveRequest::query()
                    ->where('id', $leave->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Hanya status menunggu yang bisa diproses
                if ($leave->status !== LeaveStatus::Pending) {
                    throw ValidationException::withMessages([
                        'status' => 'Pengajuan ini sudah diproses.',
                    ]);
                }

                // Tolak
                $leave->forceFill([
                    'status' => LeaveStatus::Rejected,
                    'approver_id' => $user->id,
                    'decided_at' => now(),
                    'rejection_note' => $validated['note'],
                ])->save();
            });

            $redirectUrl = $this->redirectAfterDecision($request);

            return redirect($redirectUrl)
                ->with('success', 'Pengajuan berhasil ditolak.');
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }
    }

    /**
     * Authorize: pastikan pengajuan milik Sales di area ASM.
     */
    private function authorize(LeaveRequest $leave, AsmScope $scope): void
    {
        // Harus Sales (bukan ASM)
        if ($leave->user?->role !== User::ROLE_SALES) {
            abort(404);
        }

        // Harus di area ASM
        $salesIds = $scope->salesIds();
        if (! in_array($leave->user_id, $salesIds, true)) {
            abort(404);
        }
    }

    /**
     * URL redirect setelah keputusan (kembali ke kotak masuk jika dari approval).
     */
    private function redirectAfterDecision(Request $request): string
    {
        if ($request->query('from') === 'approval') {
            return route('asm.approval.index');
        }

        return route('asm.pengajuan-sales.show', $request->route('leave'));
    }
}
