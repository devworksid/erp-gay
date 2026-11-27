<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TaskHistoryService;
use App\Support\AsmScope;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Riwayat Tugas (role ASM, READ-ONLY): task & kunjungan dalam satu periode untuk ASM sendiri
 * dan sales miliknya (users.asm_id), di area ASM (AsmScope). Logika di TaskHistoryService.
 */
class TaskHistoryController extends Controller
{
    public function index(Request $request, TaskHistoryService $service): View
    {
        $asm = $request->user();
        $scope = AsmScope::for($asm);

        // Pelaku: ASM sendiri + semua sales miliknya (termasuk nonaktif/terhapus: riwayatnya tetap ada).
        $sales = User::withTrashed()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $asm->id)
            ->orderBy('name')
            ->get(['id', 'name', 'deleted_at']);
        $users = $sales->prepend($asm);
        $areas = $scope->areas();

        $filters = $service->filters($request->query(), $users, $areas);
        $result = $service->history(
            $users->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $scope->areaIds(),
            $filters,
            (int) $request->query('page', 1),
            route('asm.task-history.index'),
        );
        $result['paginator']->appends(array_filter([
            'periode' => $filters['period'] === TaskHistoryService::DEFAULT_PERIOD ? '' : $filters['period'],
            'dari' => $filters['period'] === 'custom' ? $filters['dari'] : '',
            'sampai' => $filters['period'] === 'custom' ? $filters['sampai'] : '',
            'pelaku' => $filters['pelaku'], 'area' => $filters['area'], 'jenis' => $filters['jenis'],
            'status' => $filters['status'], 'hasil' => $filters['hasil'], 'q' => $filters['q'],
        ], fn ($v) => $v !== ''));

        return view('asm.task-history.index', [
            'filters' => $filters,
            'periods' => TaskHistoryService::PERIODS,
            'salesOptions' => $sales->reject(fn (User $u) => $u->id === $asm->id)->values(),
            'areaOptions' => $areas,
            'hasAreas' => $scope->hasAreas(),
            'asmId' => $asm->id,
        ] + $result);
    }
}
