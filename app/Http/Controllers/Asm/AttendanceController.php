<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\AttendanceStatusService;
use App\Services\SettingService;
use App\Support\AsmScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Halaman Absensi ASM: (A) absen masuk/pulang milik sendiri, (B) rekap absensi Sales di area.
 * ASM hanya bisa lihat absensi Sales di areanya. Detail absensi Sales area lain -> 404.
 */
class AttendanceController extends Controller
{
    public function __construct(
        private AttendanceService $service,
        private AttendanceStatusService $statuses,
        private SettingService $settings,
    ) {}

    /**
     * Halaman utama: bagian A (absensi saya + riwayat 7 hari) dan bagian B (rekap Sales).
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $today = AttendanceStatusService::today();
        
        // Bagian A: Absensi ASM sendiri
        $myAttendance = $this->service->getTodayAttendance($user);
        $myHistory = $this->service->getRecentHistory($user, 7);
        
        $startTime = $this->settings->get('attendance_start_time', '08:00');
        $tolerance = (int) $this->settings->get('attendance_late_tolerance', 0);
        
        // Bagian B: Filter dan rekap Sales
        $filters = $this->parseFilters($request->query());
        $salesData = $this->getSalesAttendance($user, $filters);

        return view('asm.attendances.index', [
            'myAttendance' => $myAttendance,
            'myHistory' => $myHistory,
            'startTime' => $startTime,
            'tolerance' => $tolerance,
            'today' => $today,
            'filters' => $filters,
            'sales' => $salesData['rows'],
            'stats' => $salesData['stats'],
            'salesOptions' => $salesData['salesOptions'],
            'hasAreas' => AsmScope::for($user)->hasAreas(),
        ]);
    }

    /**
     * Absen masuk (POST). Validasi foto dan lokasi wajib.
     */
    public function checkIn(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ], [
            'photo.required' => 'Foto wajib diambil.',
            'photo.image' => 'File harus berupa foto.',
            'photo.mimes' => 'Foto harus JPG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 5 MB.',
            'latitude.required' => 'Lokasi wajib diizinkan.',
            'latitude.numeric' => 'Koordinat latitude tidak valid.',
            'latitude.between' => 'Koordinat latitude tidak valid.',
            'longitude.required' => 'Lokasi wajib diizinkan.',
            'longitude.numeric' => 'Koordinat longitude tidak valid.',
            'longitude.between' => 'Koordinat longitude tidak valid.',
        ]);

        try {
            $attendance = $this->service->checkIn(
                $request->user(),
                $request->file('photo'),
                (float) $data['latitude'],
                (float) $data['longitude']
            );

            $statusLabel = $attendance->check_in_status === 'tepat_waktu' 
                ? 'tepat waktu' 
                : 'terlambat '.$attendance->late_minutes.' menit';

            return redirect()->route('asm.absensi.index')
                ->with('success', 'Absen masuk berhasil pukul '.Attendance::time($attendance->check_in_at).' WIB ('.$statusLabel.').');
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('asm.absensi.index')->with('error', $e->getMessage());
        }
    }

    /**
     * Absen pulang (POST). Validasi foto dan lokasi wajib.
     */
    public function checkOut(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ], [
            'photo.required' => 'Foto wajib diambil.',
            'photo.image' => 'File harus berupa foto.',
            'photo.mimes' => 'Foto harus JPG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 5 MB.',
            'latitude.required' => 'Lokasi wajib diizinkan.',
            'latitude.numeric' => 'Koordinat latitude tidak valid.',
            'latitude.between' => 'Koordinat latitude tidak valid.',
            'longitude.required' => 'Lokasi wajib diizinkan.',
            'longitude.numeric' => 'Koordinat longitude tidak valid.',
            'longitude.between' => 'Koordinat longitude tidak valid.',
        ]);

        try {
            $attendance = $this->service->checkOut(
                $request->user(),
                $request->file('photo'),
                (float) $data['latitude'],
                (float) $data['longitude']
            );

            return redirect()->route('asm.absensi.index')
                ->with('success', 'Absen pulang berhasil pukul '.Attendance::time($attendance->check_out_at).' WIB.');
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('asm.absensi.index')->with('error', $e->getMessage());
        }
    }

    /**
     * Detail absensi: milik sendiri atau Sales di area ASM. Sales area lain -> 404.
     */
    public function show(Request $request, Attendance $attendance): View
    {
        $user = $request->user();
        
        // Boleh lihat milik sendiri atau Sales yang asmnya adalah user ini
        if ($attendance->user_id !== $user->id) {
            $salesUser = User::find($attendance->user_id);
            abort_unless(
                $salesUser && 
                $salesUser->role === User::ROLE_SALES && 
                $salesUser->asm_id === $user->id,
                404
            );
        }

        $attendance->load('user:id,name,username,role', 'area:id,name');

        return view('asm.attendances.show', ['attendance' => $attendance]);
    }

    // -------------------------------------------------------------------------
    // Helper
    // -------------------------------------------------------------------------

    /**
     * Parse filter dari query string.
     *
     * @return array{tanggal: string, sales: ?int, status: string}
     */
    private function parseFilters(array $query): array
    {
        $today = AttendanceStatusService::today();
        $tanggal = is_scalar($query['tanggal'] ?? null) ? trim((string) $query['tanggal']) : '';
        $sales = is_numeric($query['sales'] ?? null) ? (int) $query['sales'] : null;
        $status = is_scalar($query['status'] ?? null) ? trim((string) $query['status']) : '';

        $validDate = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tanggal, $d) 
            && checkdate((int) $d[2], (int) $d[3], (int) $d[1]);

        return [
            'tanggal' => $validDate ? $tanggal : $today,
            'sales' => $sales,
            'status' => in_array($status, ['tepat_waktu', 'terlambat', 'belum_pulang', 'belum_absen'], true) ? $status : '',
        ];
    }

    /**
     * Ambil data absensi Sales di area ASM pada tanggal tertentu.
     *
     * @return array{rows: \Illuminate\Support\Collection, stats: array, salesOptions: \Illuminate\Support\Collection}
     */
    private function getSalesAttendance(User $asm, array $filters): array
    {
        $date = $filters['tanggal'];
        
        // Semua Sales aktif di area ASM (melalui asm_id)
        $allSales = User::query()
            ->operational()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $asm->id)
            ->orderBy('name')
            ->get(['id', 'name', 'username']);

        if ($allSales->isEmpty()) {
            return [
                'rows' => collect(),
                'stats' => ['aktif' => 0, 'hadir' => 0, 'terlambat' => 0, 'belum_absen' => 0],
                'salesOptions' => collect(),
            ];
        }

        // Filter berdasarkan Sales yang dipilih
        $sales = $filters['sales'] !== null && $allSales->contains('id', $filters['sales'])
            ? $allSales->where('id', $filters['sales'])
            : $allSales;

        // Ambil status absensi Sales
        $statusData = $this->statuses->forUsers($sales, $date, ['area:id,name']);

        $rows = $sales->map(function (User $user) use ($statusData) {
            $data = $statusData->get($user->id);
            $attendance = $data['attendance'];
            $status = $data['status'];

            // Tentukan status untuk filter
            $filterStatus = match (true) {
                $status->value === 'hadir' && $attendance?->check_in_status === 'tepat_waktu' => 'tepat_waktu',
                $status->value === 'terlambat' => 'terlambat',
                $attendance?->check_in_at !== null && $attendance?->check_out_at === null => 'belum_pulang',
                $status->value === 'belum_absen' => 'belum_absen',
                default => null,
            };

            return [
                'user' => $user,
                'attendance' => $attendance,
                'status' => $status,
                'filter_status' => $filterStatus,
                'check_in_time' => Attendance::time($attendance?->check_in_at),
                'check_out_time' => Attendance::time($attendance?->check_out_at),
                'area' => $attendance?->area?->name,
                'late_minutes' => $attendance?->late_minutes,
            ];
        });

        // Filter berdasarkan status yang dipilih
        if ($filters['status'] !== '') {
            $rows = $rows->filter(fn ($r) => $r['filter_status'] === $filters['status']);
        }

        // Hitung statistik (dari semua Sales, bukan dari yang difilter)
        $allStatusData = $filters['sales'] !== null 
            ? $this->statuses->forUsers($allSales, $date)
            : $statusData;

        $stats = [
            'aktif' => $allSales->count(),
            'hadir' => $allStatusData->filter(fn ($d) => in_array($d['status']->value, ['Hadir', 'Terlambat'], true))->count(),
            'terlambat' => $allStatusData->filter(fn ($d) => $d['status']->value === 'Terlambat')->count(),
            'belum_absen' => $allStatusData->filter(fn ($d) => $d['status']->value === 'BelumAbsen')->count(),
        ];

        return [
            'rows' => $rows->values(),
            'stats' => $stats,
            'salesOptions' => $allSales,
        ];
    }
}
