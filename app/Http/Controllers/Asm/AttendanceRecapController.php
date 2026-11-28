<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Rekap Absensi Sales ASM: rekap kehadiran Sales di area ASM dalam satu periode.
 * Terpisah dari halaman Absensi harian.
 */
class AttendanceRecapController extends Controller
{
    public function __construct(private AttendanceService $service) {}

    /**
     * Halaman rekap semua Sales.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $this->parseFilters($request->query());

        // Semua Sales operasional di area ASM (via asm_id)
        $allSales = User::query()
            ->operational()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $user->id)
            ->orderBy('name')
            ->get();

        if ($allSales->isEmpty()) {
            return view('asm.attendances.recap.index', [
                'filters' => $filters,
                'sales' => collect(),
                'stats' => ['avg_percent' => 0, 'total_late_days' => 0, 'total_absent' => 0, 'most_late' => null],
                'salesOptions' => collect(),
                'hasAreas' => \App\Support\AsmScope::for($user)->hasAreas(),
            ]);
        }

        // Filter berdasarkan Sales yang dipilih
        $sales = $filters['sales'] !== null && $allSales->contains('id', $filters['sales'])
            ? $allSales->where('id', $filters['sales'])
            : $allSales;

        // Ambil rekap
        $recap = $this->service->monthlyRecap($sales, $filters['from'], $filters['to']);

        // Hitung statistik agregat
        $stats = $this->calculateStats($recap);

        // Urutkan
        $sortedRecap = $this->sortRecap($recap, $filters['sort'], $filters['order']);

        return view('asm.attendances.recap.index', [
            'filters' => $filters,
            'sales' => $sortedRecap,
            'stats' => $stats,
            'salesOptions' => $allSales,
            'hasAreas' => \App\Support\AsmScope::for($user)->hasAreas(),
        ]);
    }

    /**
     * Halaman rincian satu Sales.
     */
    public function show(Request $request, User $sales)
    {
        $user = $request->user();

        // Pastikan Sales adalah milik ASM ini
        abort_unless($sales->role === User::ROLE_SALES && $sales->asm_id === $user->id, 404);

        $filters = $this->parseFilters($request->query());

        $recap = $this->service->monthlyRecap(collect([$sales]), $filters['from'], $filters['to'])->first();

        return view('asm.attendances.recap.show', [
            'filters' => $filters,
            'sales' => $sales,
            'recap' => $recap,
        ]);
    }

    /**
     * Export Excel.
     */
    public function export(Request $request)
    {
        $user = $request->user();
        $filters = $this->parseFilters($request->query());

        $allSales = User::query()
            ->operational()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $user->id)
            ->orderBy('name')
            ->get();

        if ($allSales->isEmpty()) {
            return redirect()->route('asm.absensi.rekap.index')
                ->with('error', 'Tidak ada data Sales untuk di-export.');
        }

        $sales = $filters['sales'] !== null && $allSales->contains('id', $filters['sales'])
            ? $allSales->where('id', $filters['sales'])
            : $allSales;

        $recap = $this->service->monthlyRecap($sales, $filters['from'], $filters['to']);
        $sortedRecap = $this->sortRecap($recap, $filters['sort'], $filters['order']);

        $filename = 'Rekap_Absensi_Sales_'.$filters['from'].'_'.$filters['to'].'.xlsx';

        return Excel::download(
            new \App\Exports\AttendanceRecapExport($sortedRecap, $filters),
            $filename
        );
    }

    // -------------------------------------------------------------------------
    // Helper
    // -------------------------------------------------------------------------

    /**
     * Parse filter dari query string.
     *
     * @return array{from: string, to: string, sales: ?int, sort: string, order: string}
     */
    private function parseFilters(array $query): array
    {
        $today = CarbonImmutable::now(AttendanceService::TIMEZONE)->toDateString();
        $thisMonth = substr($today, 0, 7);

        // Periode: bisa bulan (default) atau rentang custom
        $mode = is_scalar($query['mode'] ?? null) ? trim((string) $query['mode']) : '';
        $month = is_scalar($query['bulan'] ?? null) ? trim((string) $query['bulan']) : '';
        $from = is_scalar($query['dari'] ?? null) ? trim((string) $query['dari']) : '';
        $to = is_scalar($query['sampai'] ?? null) ? trim((string) $query['sampai']) : '';

        if ($mode === 'custom' && $this->isValidDate($from) && $this->isValidDate($to)) {
            $period = ['from' => $from, 'to' => $to];
        } elseif ($this->isValidMonth($month)) {
            $start = CarbonImmutable::parse($month.'-01', AttendanceService::TIMEZONE);
            $period = ['from' => $start->toDateString(), 'to' => $start->endOfMonth()->toDateString()];
        } else {
            $start = CarbonImmutable::parse($thisMonth.'-01', AttendanceService::TIMEZONE);
            $period = ['from' => $start->toDateString(), 'to' => $start->endOfMonth()->toDateString()];
        }

        $sales = is_numeric($query['sales'] ?? null) ? (int) $query['sales'] : null;
        $sort = in_array($query['sort'] ?? '', ['name', 'percent', 'late_days', 'absent'], true) ? $query['sort'] : 'name';
        $order = ($query['order'] ?? '') === 'desc' ? 'desc' : 'asc';

        return array_merge($period, compact('sales', 'sort', 'order'));
    }

    private function isValidDate(string $date): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $d) && checkdate((int) $d[2], (int) $d[3], (int) $d[1]);
    }

    private function isValidMonth(string $month): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})$/', $month, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12;
    }

    private function calculateStats($recap): array
    {
        if ($recap->isEmpty()) {
            return ['avg_percent' => 0, 'total_late_days' => 0, 'total_absent' => 0, 'most_late' => null];
        }

        $validPercents = $recap->pluck('percent')->filter(fn ($p) => $p !== null);
        $avgPercent = $validPercents->isNotEmpty() ? (int) round($validPercents->average()) : 0;
        $totalLateDays = $recap->sum('late_days');
        $totalAbsent = $recap->sum('absent');
        
        $mostLate = $recap->sortByDesc('late_days')->first();
        $mostLateData = $mostLate && $mostLate['late_days'] > 0 
            ? ['name' => $mostLate['user']->name, 'count' => $mostLate['late_days']]
            : null;

        return [
            'avg_percent' => $avgPercent,
            'total_late_days' => $totalLateDays,
            'total_absent' => $totalAbsent,
            'most_late' => $mostLateData,
        ];
    }

    private function sortRecap($recap, string $sort, string $order)
    {
        $direction = $order === 'desc' ? 'desc' : 'asc';

        return match ($sort) {
            'percent' => $recap->sortBy(fn ($r) => $r['percent'] ?? -1, SORT_REGULAR, $direction === 'desc'),
            'late_days' => $recap->sortBy('late_days', SORT_REGULAR, $direction === 'desc'),
            'absent' => $recap->sortBy('absent', SORT_REGULAR, $direction === 'desc'),
            default => $recap->sortBy(fn ($r) => $r['user']->name, SORT_REGULAR, $direction === 'desc'),
        };
    }
}
