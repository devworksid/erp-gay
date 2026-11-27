<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Controller;
use App\Services\AreaScheduleService;
use App\Support\AsmScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Jadwal Area (role ASM, READ-ONLY): pantau kunjungan semua sales milik ASM di area ASM pada
 * satu tanggal. Halaman memuat data awal; peta & pembaruan otomatis (60 detik, hanya hari ini)
 * memakai endpoint data(). Pengaturan task ada di Mapping Task.
 */
class ScheduleController extends Controller
{
    public const NO_AREA_MESSAGE = 'Anda belum ditugaskan ke area mana pun. Hubungi Master.';

    public function __construct(private readonly AreaScheduleService $service)
    {
    }

    public function index(Request $request): View
    {
        $asm = $request->user();
        $salesOptions = $this->service->salesOptions($asm);
        $filters = $this->service->filters($request->query(), $salesOptions);
        $day = CarbonImmutable::parse($filters['date'])->locale('id');

        return view('asm.schedule.index', [
            'filters'      => $filters,
            'salesOptions' => $salesOptions,
            'payload'      => $this->service->payload($asm, $filters),
            'hasAreas'     => AsmScope::for($asm)->hasAreas(),
            'dateInfo'     => [
                'label' => $day->isoFormat('dddd, D MMMM YYYY'),
                'prev'  => $day->subDay()->toDateString(),
                'next'  => $day->addDay()->toDateString(),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $asm = $request->user();
        $filters = $this->service->filters($request->query(), $this->service->salesOptions($asm));

        return response()->json($this->service->payload($asm, $filters));
    }
}
