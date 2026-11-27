<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Services\DailyTaskSummaryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Daily Task per Area (role master): pantau task kunjungan harian yang dibuat ASM.
 * READ-ONLY. Pembuatan task (ASM) & check-in (Sales) dibuat terpisah nanti.
 */
class DailyTaskController extends Controller
{
    public function index(Request $request, DailyTaskSummaryService $service): View
    {
        $filters = $service->filters($request->query());
        $options = $service->options($filters);

        // Sales yang bukan bagian dari area terpilih diabaikan (pilihan sales ikut area).
        if ($filters['sales'] !== '' && $filters['area'] !== ''
            && ! $options['sales']->contains('id', (int) $filters['sales'])) {
            $filters['sales'] = '';
        }

        return view('master.daily-tasks.index', [
            'filters' => $filters,
            'options' => $options,
            'summary' => $service->summarize($filters),
        ]);
    }
}
