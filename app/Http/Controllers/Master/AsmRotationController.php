<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\EndAsmRotationRequest;
use App\Http\Requests\Master\StoreAsmRotationRequest;
use App\Http\Requests\Master\UpdateAsmRotationRequest;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\User;
use App\Services\AsmRotationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Rotasi Area ASM (role master): master membagi area kerja tiap ASM per periode.
 * Validasi lewat Form Request, aturan bisnis lewat AsmRotationService.
 */
class AsmRotationController extends Controller
{
    public const PER_PAGE = 15;

    /** Nilai filter status di query string. Kosong = berjalan + terjadwal. */
    public const STATUS_FILTERS = ['semua', AsmAreaRotation::STATUS_RUNNING, AsmAreaRotation::STATUS_SCHEDULED, AsmAreaRotation::STATUS_FINISHED];

    public function __construct(private readonly AsmRotationService $service)
    {
    }

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $rotations = AsmAreaRotation::query()
            ->select('asm_area_rotations.*')
            ->join('areas', 'areas.id', '=', 'asm_area_rotations.area_id')
            ->with(['asm:id,name,username,deleted_at', 'area:id,name'])
            ->when($filters['q'] !== '', function (Builder $q) use ($filters) {
                $term = '%'.addcslashes($filters['q'], '%_\\').'%';
                $q->where(fn (Builder $w) => $w
                    ->where('areas.name', 'like', $term)
                    ->orWhereHas('asm', fn (Builder $a) => $a->where('name', 'like', $term)->orWhere('username', 'like', $term)));
            })
            ->when($filters['area'] !== '', fn (Builder $q) => $q->where('asm_area_rotations.area_id', $filters['area']))
            ->when($filters['asm'] !== '', fn (Builder $q) => $q->where('asm_area_rotations.asm_id', $filters['asm']))
            ->when($filters['status'] === '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->running()->orWhere(fn (Builder $s) => $s->scheduled())))
            ->when($filters['status'] === AsmAreaRotation::STATUS_RUNNING, fn (Builder $q) => $q->running())
            ->when($filters['status'] === AsmAreaRotation::STATUS_SCHEDULED, fn (Builder $q) => $q->scheduled())
            ->when($filters['status'] === AsmAreaRotation::STATUS_FINISHED, fn (Builder $q) => $q->finished())
            ->orderByStatus()
            ->orderBy('areas.name')
            ->orderBy('asm_area_rotations.start_date')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $activeAreas = Area::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $uncovered = Area::query()->where('is_active', true)->uncoveredToday()->orderBy('name')->get(['id', 'name']);

        return view('master.asm-rotations.index', [
            'rotations'      => $rotations,
            'filters'        => $filters,
            'totalRotations' => AsmAreaRotation::count(),
            'stats'          => [
                'covered'   => $activeAreas->count() - $uncovered->count(),
                'areas'     => $activeAreas->count(),
                'uncovered' => $uncovered->count(),
                'scheduled' => AsmAreaRotation::query()->scheduled()->count(),
            ],
            'uncoveredAreas' => $uncovered,
            'areaOptions'    => Area::orderBy('name')->get(['id', 'name', 'is_active']),
            'asmOptions'     => User::query()->where('role', User::ROLE_ASM)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): View
    {
        $rotation = new AsmAreaRotation([
            'area_id' => ctype_digit((string) $request->query('area_id')) ? (int) $request->query('area_id') : null,
            'start_date' => AsmAreaRotation::today(),
        ]);

        return view('master.asm-rotations.create', $this->formData($rotation));
    }

    public function store(StoreAsmRotationRequest $request): RedirectResponse
    {
        $rotation = $this->service->create($request->validated(), $request->user());

        return redirect()
            ->route('master.asm-rotations.index')
            ->with('success', $this->message($rotation, 'disimpan'));
    }

    public function edit(AsmAreaRotation $rotation): View|RedirectResponse
    {
        if ($rotation->isFinished()) {
            return redirect()
                ->route('master.asm-rotations.index')
                ->with('error', 'Rotasi yang sudah selesai tidak bisa diubah.');
        }

        $rotation->loadMissing(['asm:id,name,username,deleted_at', 'area:id,name']);

        return view('master.asm-rotations.edit', $this->formData($rotation));
    }

    public function update(UpdateAsmRotationRequest $request, AsmAreaRotation $rotation): RedirectResponse
    {
        if ($rotation->isFinished()) {
            return redirect()
                ->route('master.asm-rotations.index')
                ->with('error', 'Rotasi yang sudah selesai tidak bisa diubah.');
        }

        $rotation = $this->service->update($rotation, $request->validated());

        return redirect()
            ->route('master.asm-rotations.index')
            ->with('success', $this->message($rotation, 'disimpan'));
    }

    public function destroy(AsmAreaRotation $rotation): RedirectResponse
    {
        $message = $this->message($rotation, 'dihapus');

        try {
            $this->service->delete($rotation);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $message);
    }

    public function end(EndAsmRotationRequest $request, AsmAreaRotation $rotation): RedirectResponse
    {
        try {
            $rotation = $this->service->end($rotation, $request->validated('end_date'), $request->user());
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $this->message($rotation, 'diakhiri'));
    }

    /**
     * "Rotasi Suwanto di area Mojosari berhasil disimpan."
     */
    private function message(AsmAreaRotation $rotation, string $action): string
    {
        $rotation->loadMissing(['asm:id,name,deleted_at', 'area:id,name']);

        return "Rotasi {$rotation->asm?->name} di area {$rotation->area?->name} berhasil {$action}.";
    }

    /**
     * Data form tambah/ubah. Info pemegang area & area ASM dikirim sebagai JSON
     * (dibaca Alpine, tanpa AJAX).
     *
     * @return array<string, mixed>
     */
    private function formData(AsmAreaRotation $rotation): array
    {
        $asms = User::query()
            ->where('role', User::ROLE_ASM)
            ->operational()
            ->with(['activeAreas' => fn ($q) => $q->orderBy('areas.name')->select(['areas.id', 'areas.name'])])
            ->orderBy('name')
            ->get(['id', 'name', 'username']);

        $areas = Area::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        // Pemegang area saat ini atau berikutnya (berjalan, lalu terjadwal terdekat), selain rotasi ini.
        $holders = AsmAreaRotation::query()
            ->with('asm:id,name,deleted_at')
            ->where(fn (Builder $q) => $q->running()->orWhere(fn (Builder $s) => $s->scheduled()))
            ->when($rotation->exists, fn (Builder $q) => $q->whereKeyNot($rotation->id))
            ->orderByStatus()
            ->orderBy('start_date')
            ->get()
            ->unique('area_id')
            ->mapWithKeys(fn (AsmAreaRotation $r) => [$r->area_id => [
                'asm' => $r->asm?->name,
                'since' => AsmAreaRotation::formatDate($r->start_date),
                'until' => $r->end_date ? AsmAreaRotation::formatDate($r->end_date) : null,
                'status' => $r->status,
            ]]);

        return [
            'rotation'    => $rotation,
            'asmOptions'  => $asms,
            'areaOptions' => $areas,
            'asmAreas'    => $asms->mapWithKeys(fn (User $asm) => [$asm->id => $asm->activeAreas->pluck('name')->all()]),
            'areaHolders' => $holders,
        ];
    }

    /**
     * @return array{q: string, area: string, asm: string, status: string}
     */
    private function filters(Request $request): array
    {
        $status = (string) $request->query('status', '');
        $area = (string) $request->query('area', '');
        $asm = (string) $request->query('asm', '');

        return [
            'q'      => trim(mb_substr((string) $request->query('q', ''), 0, 100)),
            'area'   => ctype_digit($area) ? $area : '',
            'asm'    => ctype_digit($asm) ? $asm : '',
            'status' => in_array($status, self::STATUS_FILTERS, true) ? $status : '',
        ];
    }
}
