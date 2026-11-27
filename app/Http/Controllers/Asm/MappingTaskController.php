<?php

namespace App\Http\Controllers\Asm;

use App\Enums\DailyTaskStatus;
use App\Enums\OutletOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Asm\CancelMappingTaskRequest;
use App\Http\Requests\Asm\CopyMappingTaskRequest;
use App\Http\Requests\Asm\MappingTaskMessages;
use App\Http\Requests\Asm\StoreMappingTaskRequest;
use App\Http\Requests\Asm\UpdateMappingTaskRequest;
use App\Models\Area;
use App\Models\DailyTask;
use App\Models\User;
use App\Models\Visit;
use App\Enums\VisitStatus;
use App\Services\TaskMappingService;
use App\Support\AsmScope;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Mapping Task (role ASM): buat & atur task kunjungan harian untuk sales milik ASM.
 * Aturan bisnis di TaskMappingService; validasi input di Form Request.
 * Task milik ASM lain (daily_tasks.asm_id) -> 404.
 */
class MappingTaskController extends Controller
{
    public const NO_AREA_MESSAGE = 'Anda belum ditugaskan ke area mana pun. Hubungi Master.';

    public const NO_SALES_MESSAGE = 'Anda belum punya sales aktif. Ajukan akun sales lewat menu Akun Sales.';

    public function __construct(private readonly TaskMappingService $service)
    {
    }

    // ------------------------------------------------------------------
    // Daftar
    // ------------------------------------------------------------------

    public function index(Request $request): View
    {
        $asm = $request->user();
        $scope = AsmScope::for($asm);
        $sales = $this->service->salesOf($asm);
        $date = $this->dateParam($request->query('date')) ?? DailyTask::today();

        $get = fn (string $key) => is_scalar($request->query($key)) ? trim((string) $request->query($key)) : '';
        $salesFilter = $get('sales');
        $status = $get('status');
        $filters = [
            'sales'  => ctype_digit($salesFilter) && $sales->contains('id', (int) $salesFilter) ? $salesFilter : '',
            'status' => in_array($status, DailyTaskStatus::values(), true) ? $status : '',
            'q'      => mb_substr($get('q'), 0, 100),
        ];

        $all = DailyTask::query()
            ->forAsm($asm->id)
            ->onDate($date)
            ->with(['outlet:id,code,name,address,order_status,deleted_at', 'sales:id,name,username,area_id,deleted_at'])
            ->get()
            ->sortBy([
                fn (DailyTask $a, DailyTask $b) => ($a->sequence ?? PHP_INT_MAX) <=> ($b->sequence ?? PHP_INT_MAX),
                fn (DailyTask $a, DailyTask $b) => $a->id <=> $b->id,
            ])
            ->values();

        $term = Str::lower($filters['q']);
        $filtered = $all
            ->when($filters['sales'] !== '', fn (Collection $c) => $c->where('sales_id', (int) $filters['sales']))
            ->when($filters['status'] !== '', fn (Collection $c) => $c->filter(fn (DailyTask $t) => $t->effective_status->value === $filters['status']))
            ->when($term !== '', fn (Collection $c) => $c->filter(fn (DailyTask $t) => Str::contains(Str::lower($t->outlet?->name.' '.$t->outlet?->code), $term)))
            ->values();

        // Sales di kartu: sales operasional + sales lain yang punya task di tanggal itu.
        $people = $sales->keyBy('id');
        foreach ($all as $task) {
            if ($task->sales && ! $people->has($task->sales_id)) {
                $people->put($task->sales_id, $task->sales);
            }
        }
        $areaIds = $this->service->salesAreaIdsOn($people->values(), $date);
        $areaNames = Area::query()->whereIn('id', array_filter($areaIds))->pluck('name', 'id');

        $groups = $filtered->groupBy('sales_id')->map(function (Collection $tasks, $salesId) use ($people, $all, $areaIds, $areaNames) {
            $own = $all->where('sales_id', $salesId);
            $total = $own->count();
            $done = $own->filter(fn (DailyTask $t) => $t->effective_status === DailyTaskStatus::Selesai)->count();
            $areaId = $areaIds[$salesId] ?? null;

            return [
                'sales'   => $people->get($salesId),
                'area'    => $areaId ? ($areaNames[$areaId] ?? null) : null,
                'tasks'   => $tasks->values(),
                'total'   => $total,
                'done'    => $done,
                'percent' => $total > 0 ? (int) round($done / $total * 100) : 0,
            ];
        })->sortBy(fn (array $g) => Str::lower((string) $g['sales']?->name))->values();

        $count = fn (DailyTaskStatus ...$statuses) => $all->filter(fn (DailyTask $t) => in_array($t->effective_status, $statuses, true))->count();
        $day = CarbonImmutable::parse($date)->locale('id');

        return view('asm.mapping-tasks.index', [
            'filters'  => $filters,
            'date'     => $date,
            'dateInfo' => [
                'label'   => $day->isoFormat('dddd, D MMMM YYYY'),
                'isToday' => $date === DailyTask::today(),
                'isPast'  => $date < DailyTask::today(),
                'prev'    => $day->subDay()->toDateString(),
                'next'    => $day->addDay()->toDateString(),
            ],
            'stats' => [
                'total'     => $all->count(),
                'done'      => $count(DailyTaskStatus::Selesai),
                'pending'   => $count(DailyTaskStatus::Dijadwalkan, DailyTaskStatus::Berjalan),
                'missed'    => $count(DailyTaskStatus::Terlewat),
                'cancelled' => $count(DailyTaskStatus::Dibatalkan),
                'sales'     => $all->pluck('sales_id')->unique()->count(),
            ],
            'groups'          => $groups,
            'filteredCount'   => $filtered->count(),
            'salesOptions'    => $sales,
            'salesWithout'    => $sales->whereNotIn('id', $all->pluck('sales_id')->unique())->values(),
            'hasAreas'        => $scope->hasAreas(),
            'hasSales'        => $sales->isNotEmpty(),
            'canReorder'      => $filters['status'] === '' && $filters['q'] === '',
        ]);
    }

    // ------------------------------------------------------------------
    // Tambah
    // ------------------------------------------------------------------

    public function create(Request $request): View|RedirectResponse
    {
        $asm = $request->user();
        if ($redirect = $this->guardCanCreate($asm)) {
            return $redirect;
        }

        $sales = $this->service->salesOf($asm);
        $date = $this->dateParam($request->query('date'));
        $date = $date !== null && $date >= DailyTask::today() ? $date : DailyTask::today();
        $salesId = ctype_digit((string) $request->query('sales_id')) ? (int) $request->query('sales_id') : null;
        $selected = $salesId ? $sales->firstWhere('id', $salesId) : null;

        $area = null;
        $areaError = null;
        $outlets = collect();

        if ($selected) {
            $area = $this->service->salesAreaOn($selected, $date);
            $areaId = $this->service->assignableAreaId($asm, $selected, $date);

            if ($area === null) {
                $areaError = "{$selected->name} belum punya area pada tanggal itu. Atur lewat menu Rotasi Area Sales.";
            } elseif ($areaId === null) {
                $areaError = "Pada tanggal itu {$selected->name} bertugas di {$area->name}, yang bukan area Anda.";
            } else {
                $outlets = $this->outletRows($areaId, $selected->id, $date);
            }
        }

        return view('asm.mapping-tasks.create', [
            'salesOptions' => $sales,
            'selected'     => $selected,
            'date'         => $date,
            'dateLabel'    => CarbonImmutable::parse($date)->locale('id')->isoFormat('dddd, D MMMM YYYY'),
            'area'         => $area,
            'areaError'    => $areaError,
            'outlets'      => $outlets,
        ]);
    }

    public function store(StoreMappingTaskRequest $request): RedirectResponse
    {
        $asm = $request->user();
        $sales = User::query()->findOrFail($request->validated('sales_id'));
        $date = Carbon::parse($request->validated('task_date'));

        $result = $this->service->createMany($asm, $sales, $date, $request->validated('outlet_ids'), $request->validated('notes'));

        return redirect()
            ->route('asm.mapping-tasks.index', ['date' => $date->toDateString()])
            ->with('success', "{$result['created']} task dibuat, {$result['skipped']} dilewati (sudah ada).");
    }

    // ------------------------------------------------------------------
    // Ubah, batalkan, hapus
    // ------------------------------------------------------------------

    public function edit(Request $request, DailyTask $task): View|RedirectResponse
    {
        $asm = $request->user();
        $this->ensureOwned($asm, $task);

        if (! TaskMappingService::canEdit($task)) {
            return $this->toIndex($task, 'error', 'Hanya task dijadwalkan (hari ini atau nanti) yang bisa diubah.');
        }

        $task->loadMissing(['sales:id,name,username,area_id,deleted_at', 'outlet:id,code,name,address,area_id,deleted_at']);
        $date = $task->task_date->toDateString();
        $areaId = $task->sales ? $this->service->assignableAreaId($asm, $task->sales, $date) : null;

        $outlets = $areaId
            ? $this->service->assignableOutlets($areaId)->orderBy('name')->get(['id', 'code', 'name'])
            : collect();
        if ($task->outlet && ! $outlets->contains('id', $task->outlet_id)) {
            $outlets->prepend($task->outlet);
        }

        return view('asm.mapping-tasks.edit', [
            'task'    => $task,
            'outlets' => $outlets,
            'area'    => $areaId ? Area::find($areaId) : null,
        ]);
    }

    public function update(UpdateMappingTaskRequest $request, DailyTask $task): RedirectResponse
    {
        $this->ensureOwned($request->user(), $task);

        try {
            $task = $this->service->update($request->user(), $task, $request->validated());
        } catch (ValidationException $e) {
            if (isset($e->errors()['task'])) {
                return $this->toIndex($task, 'error', $e->errors()['task'][0]);
            }
            throw $e;
        }

        return $this->toIndex($task, 'success', 'Task '.$this->outletName($task).' berhasil disimpan.');
    }

    public function cancel(CancelMappingTaskRequest $request, DailyTask $task): RedirectResponse
    {
        $this->ensureOwned($request->user(), $task);

        try {
            $this->service->cancel($task, $request->validated('cancelled_reason'));
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Task '.$this->outletName($task).' dibatalkan.');
    }

    public function destroy(Request $request, DailyTask $task): RedirectResponse
    {
        $this->ensureOwned($request->user(), $task);
        $name = $this->outletName($task);

        try {
            $this->service->delete($task);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Task {$name} dihapus.");
    }

    /** Simpan urutan baru (JSON, tanpa reload). */
    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sales_id' => ['required', 'integer'],
            'date'     => ['required', 'date_format:Y-m-d'],
            'ids'      => ['required', 'array', 'min:1'],
            'ids.*'    => ['integer'],
        ], MappingTaskMessages::all());

        $asm = $request->user();
        $sales = $this->service->salesOf($asm)->firstWhere('id', (int) $data['sales_id']);
        abort_if($sales === null, 404);

        $this->service->reorder($asm, $sales, Carbon::parse($data['date']), $data['ids']);

        return response()->json(['message' => 'Urutan disimpan.']);
    }

    // ------------------------------------------------------------------
    // Salin jadwal
    // ------------------------------------------------------------------

    public function copyForm(Request $request): View|RedirectResponse
    {
        $asm = $request->user();
        if ($redirect = $this->guardCanCreate($asm)) {
            return $redirect;
        }

        $today = DailyTask::today();
        $from = $this->dateParam($request->query('from')) ?? $today;
        $to = $this->dateParam($request->query('to')) ?? CarbonImmutable::parse($from)->addDay()->toDateString();
        if ($to < $today) {
            $to = $today;
        }

        $sales = $this->service->salesOf($asm);
        $sourceCounts = DailyTask::query()
            ->forAsm($asm->id)
            ->onDate($from)
            ->whereIn('sales_id', $sales->pluck('id'))
            ->where('status', '!=', DailyTaskStatus::Dibatalkan->value)
            ->selectRaw('sales_id, COUNT(*) as total')
            ->groupBy('sales_id')
            ->pluck('total', 'sales_id');

        $withTasks = $sales->filter(fn (User $s) => ($sourceCounts[$s->id] ?? 0) > 0)->pluck('id')->all();
        $preview = $to !== $from && $withTasks !== []
            ? $this->service->previewCopy($asm, $from, $to, $withTasks)['perSales']
            : [];

        $label = fn (string $d) => CarbonImmutable::parse($d)->locale('id')->isoFormat('dddd, D MMMM YYYY');

        return view('asm.mapping-tasks.copy', [
            'from'         => $from,
            'to'           => $to,
            'fromLabel'    => $label($from),
            'toLabel'      => $label($to),
            'salesOptions' => $sales,
            'sourceCounts' => $sourceCounts,
            'preview'      => $preview,
            'defaultIds'   => $withTasks,
        ]);
    }

    public function copy(CopyMappingTaskRequest $request): RedirectResponse
    {
        $asm = $request->user();
        $to = Carbon::parse($request->validated('to'));

        $result = $this->service->copyFromDate($asm, Carbon::parse($request->validated('from')), $to, $request->validated('sales_ids'));

        $skipped = collect($result['perSales'])
            ->filter(fn (array $row) => $row['skipped'] !== [])
            ->map(fn (array $row) => ['name' => $row['name'], 'items' => $row['skipped']])
            ->values()
            ->all();

        return redirect()
            ->route('asm.mapping-tasks.index', ['date' => $to->toDateString()])
            ->with('success', "{$result['created']} task disalin, {$result['skipped']} dilewati.")
            ->with('copySkipped', $skipped);
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

    /**
     * Baris checklist outlet untuk halaman tambah.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function outletRows(int $areaId, int $salesId, string $date): Collection
    {
        $outlets = $this->service->assignableOutlets($areaId)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'address', 'order_status']);

        $taken = DailyTask::query()->forSales($salesId)->onDate($date)->pluck('outlet_id')->map(fn ($id) => (int) $id)->all();

        // Kunjungan SELESAI terakhir per outlet (oleh siapa pun), dari tabel visits: satu query.
        $lastVisit = Visit::query()
            ->whereIn('outlet_id', $outlets->pluck('id'))
            ->where('status', VisitStatus::Selesai->value)
            ->selectRaw('outlet_id, MAX(check_in_at) as last_at')
            ->groupBy('outlet_id')
            ->pluck('last_at', 'outlet_id')
            ->map(fn ($at) => CarbonImmutable::parse($at, 'UTC')->setTimezone(Visit::TIMEZONE));

        return $outlets->map(fn ($o) => [
            'id'          => $o->id,
            'code'        => $o->code,
            'name'        => $o->name,
            'address'     => Str::limit((string) $o->address, 70),
            'status'      => $o->order_status?->value ?? OutletOrderStatus::BelumOrder->value,
            'statusLabel' => $o->order_status_label,
            'statusClass' => $o->order_status?->textClass() ?? '',
            'lastVisit'   => isset($lastVisit[$o->id]) ? $lastVisit[$o->id]->locale('id')->isoFormat('D MMM YYYY') : null,
            // Untuk urutan "Paling lama tidak dikunjungi" (null = belum pernah, paling atas).
            'lastVisitAt' => isset($lastVisit[$o->id]) ? $lastVisit[$o->id]->getTimestamp() : null,
            'taken'       => in_array((int) $o->id, $taken, true),
        ])->values();
    }

    private function guardCanCreate(User $asm): ?RedirectResponse
    {
        if (! AsmScope::for($asm)->hasAreas()) {
            return redirect()->route('asm.mapping-tasks.index')->with('error', self::NO_AREA_MESSAGE);
        }
        if ($this->service->salesOf($asm)->isEmpty()) {
            return redirect()->route('asm.mapping-tasks.index')->with('error', self::NO_SALES_MESSAGE);
        }

        return null;
    }

    /** Task milik ASM lain -> 404. */
    private function ensureOwned(User $asm, DailyTask $task): void
    {
        abort_unless((int) $task->asm_id === (int) $asm->id, 404);
    }

    private function dateParam(mixed $value): ?string
    {
        $value = is_string($value) ? $value : '';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? $value : null;
    }

    private function outletName(DailyTask $task): string
    {
        return (string) ($task->outlet()->value('name') ?? '');
    }

    private function toIndex(DailyTask $task, string $type, string $message): RedirectResponse
    {
        return redirect()
            ->route('asm.mapping-tasks.index', ['date' => $task->task_date->toDateString()])
            ->with($type, $message);
    }
}
