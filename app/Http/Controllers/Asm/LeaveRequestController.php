<?php

namespace App\Http\Controllers\Asm;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Asm\StoreLeaveRequestRequest;
use App\Models\LeaveRequest;
use App\Services\AttendanceStatusService;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Pengajuan cuti/sakit/izin milik ASM. Disetujui oleh Master (muncul di Approval Master).
 */
class LeaveRequestController extends Controller
{
    private const TZ = 'Asia/Jakarta';

    /**
     * Daftar pengajuan milik ASM yang login.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        
        // Filter
        $filters = $this->parseFilters($request->query());
        
        // Query pengajuan milik user yang login
        $query = LeaveRequest::query()
            ->where('user_id', $user->id)
            ->with('approver:id,name')
            ->orderByDesc('created_at');
        
        // Filter jenis
        if ($filters['type'] !== '') {
            $query->where('type', $filters['type']);
        }
        
        // Filter status
        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }
        
        // Filter tahun
        if ($filters['year'] !== null) {
            $query->whereYear('start_date', $filters['year']);
        }
        
        $items = $query->paginate(20)->withQueryString();
        
        // Hitung stats
        $currentYear = CarbonImmutable::now(self::TZ)->year;
        $stats = [
            'pending' => LeaveRequest::where('user_id', $user->id)->where('status', LeaveStatus::Pending)->count(),
            'approved' => LeaveRequest::where('user_id', $user->id)->where('status', LeaveStatus::Approved)->count(),
            'rejected' => LeaveRequest::where('user_id', $user->id)->where('status', LeaveStatus::Rejected)->count(),
            'total_days' => $this->calculateApprovedDays($user->id, $currentYear),
        ];
        
        // Tahun untuk filter (ambil manual dari collection untuk kompatibilitas lintas database)
        $years = LeaveRequest::where('user_id', $user->id)
            ->get(['start_date'])
            ->pluck('start_date')
            ->map(fn ($date) => $date->year)
            ->unique()
            ->sort()
            ->values();
        
        return view('asm.leave-requests.index', compact('items', 'filters', 'stats', 'years'));
    }

    /**
     * Form pengajuan baru.
     */
    public function create(): View
    {
        return view('asm.leave-requests.create');
    }

    /**
     * Simpan pengajuan baru.
     */
    public function store(StoreLeaveRequestRequest $request): RedirectResponse
    {
        $data = $request->validated();
        
        // Simpan lampiran jika ada
        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store('leave_attachments', 'private');
        }
        
        $data['user_id'] = $request->user()->id;
        $data['status'] = LeaveStatus::Pending;
        
        $leave = LeaveRequest::create($data);
        
        return redirect()->route('asm.pengajuan.show', $leave)
            ->with('success', 'Pengajuan berhasil dibuat dan menunggu persetujuan Master.');
    }

    /**
     * Detail pengajuan. Hanya milik sendiri.
     */
    public function show(Request $request, LeaveRequest $leave): View
    {
        // Pastikan pengajuan milik user yang login
        abort_unless($leave->user_id === $request->user()->id, 404);
        
        $leave->load('approver:id,name');
        
        // Hitung jumlah hari
        $dates = CarbonPeriod::create($leave->start_date->toDateString(), $leave->end_date->toDateString());
        $workDays = 0;
        $totalDays = 0;
        foreach ($dates as $date) {
            $totalDays++;
            if (AttendanceStatusService::isWorkDay($date->toDateString())) {
                $workDays++;
            }
        }
        
        return view('asm.leave-requests.show', compact('leave', 'workDays', 'totalDays'));
    }

    /**
     * Batalkan pengajuan (hanya jika masih pending).
     */
    public function cancel(Request $request, LeaveRequest $leave): RedirectResponse
    {
        // Pastikan pengajuan milik user yang login
        abort_unless($leave->user_id === $request->user()->id, 404);
        
        // Hanya bisa dibatalkan jika masih pending
        if ($leave->status !== LeaveStatus::Pending) {
            return redirect()->route('asm.pengajuan.show', $leave)
                ->with('error', 'Pengajuan tidak dapat dibatalkan karena sudah diproses.');
        }
        
        DB::transaction(function () use ($leave) {
            $leave->update([
                'status' => LeaveStatus::Cancelled,
                'cancelled_at' => now(),
            ]);
        });
        
        return redirect()->route('asm.pengajuan.index')
            ->with('success', 'Pengajuan berhasil dibatalkan.');
    }

    /**
     * Parse filter dari query string.
     *
     * @return array{type: string, status: string, year: ?int}
     */
    private function parseFilters(array $query): array
    {
        $type = is_scalar($query['type'] ?? null) ? trim((string) $query['type']) : '';
        $status = is_scalar($query['status'] ?? null) ? trim((string) $query['status']) : '';
        $year = is_numeric($query['year'] ?? null) ? (int) $query['year'] : null;
        
        return [
            'type' => in_array($type, LeaveType::values(), true) ? $type : '',
            'status' => in_array($status, LeaveStatus::values(), true) ? $status : '',
            'year' => $year,
        ];
    }

    /**
     * Hitung total hari kerja cuti yang disetujui dalam satu tahun.
     */
    private function calculateApprovedDays(int $userId, int $year): int
    {
        $leaves = LeaveRequest::query()
            ->where('user_id', $userId)
            ->where('status', LeaveStatus::Approved)
            ->where('type', LeaveType::Cuti)
            ->where(function ($q) use ($year) {
                $q->whereYear('start_date', $year)
                  ->orWhereYear('end_date', $year);
            })
            ->get();
        
        $totalDays = 0;
        foreach ($leaves as $leave) {
            $dates = CarbonPeriod::create(
                max($leave->start_date->toDateString(), "$year-01-01"),
                min($leave->end_date->toDateString(), "$year-12-31")
            );
            foreach ($dates as $date) {
                if (AttendanceStatusService::isWorkDay($date->toDateString())) {
                    $totalDays++;
                }
            }
        }
        
        return $totalDays;
    }
}
