<?php

namespace App\Http\Controllers\Asm;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderService;
use App\Support\AsmScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Rekap Order (role ASM): verifikasi order yang dibuat Sales di area ASM.
 * Order yang dibuat ASM sendiri sudah langsung terverifikasi, tidak masuk antrean ini.
 *
 * - Hanya order Sales di area ASM (AsmScope).
 * - Order di luar area -> 404.
 */
class OrderRecapController extends Controller
{
    public function __construct(
        private readonly OrderService $service,
        private readonly \App\Services\AsmApprovalInboxService $approvalInbox,
    ) {}

    /**
     * Daftar order Sales yang perlu diverifikasi (filter default: Menunggu, hari ini).
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $scope = AsmScope::for($user);
        $areaIds = $scope->areaIds();

        if ($areaIds === []) {
            return view('asm.order-recap.index', [
                'orders' => collect(),
                'stats' => ['pending_count' => 0, 'pending_value' => 0, 'verified' => 0, 'rejected' => 0],
                'recapBySales' => collect(),
                'filters' => $this->filters($request),
                'salesOptions' => collect(),
                'hasAreas' => false,
            ]);
        }

        $filters = $this->filters($request);
        [$from, $to] = $this->dateRange($filters['dari'], $filters['sampai']);

        // Base query: order Sales (bukan ASM) di area ASM
        $base = Order::query()
            ->forArea($areaIds)
            ->inPeriod($from, $to)
            ->whereHas('creator', fn ($q) => $q->where('role', User::ROLE_SALES));

        // Statistik
        $stats = (clone $base)
            ->when($filters['sales'], fn ($q) => $q->createdBy($filters['sales']))
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as pending_count', [OrderStatus::MenungguVerifikasi->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN total ELSE 0 END), 0) as pending_value', [OrderStatus::MenungguVerifikasi->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as verified', [OrderStatus::Terverifikasi->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as rejected', [OrderStatus::Ditolak->value])
            ->toBase()
            ->first();

        // Rekap per Sales
        $recapBySales = (clone $base)
            ->join('users', 'users.id', '=', 'orders.created_by')
            ->groupBy('orders.created_by', 'users.name')
            ->selectRaw('orders.created_by, users.name as sales_name, COUNT(*) as total_count')
            ->selectRaw('COALESCE(SUM(orders.total), 0) as total_value')
            ->selectRaw('COALESCE(SUM(CASE WHEN orders.status = ? THEN 1 ELSE 0 END), 0) as pending_count', [OrderStatus::MenungguVerifikasi->value])
            ->orderBy('pending_count', 'desc')
            ->orderBy('users.name')
            ->get();

        // Daftar order
        $orders = $base
            ->search($filters['q'])
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['sales'], fn ($q) => $q->createdBy($filters['sales']))
            ->with('outlet:id,code,name,deleted_at', 'creator:id,name,deleted_at')
            ->withCount('items')
            ->orderByDesc('order_date')
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        // Options untuk select Sales
        $salesOptions = User::query()
            ->operational()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $user->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('asm.order-recap.index', [
            'orders' => $orders,
            'stats' => [
                'pending_count' => (int) $stats->pending_count,
                'pending_value' => (int) $stats->pending_value,
                'verified' => (int) $stats->verified,
                'rejected' => (int) $stats->rejected,
            ],
            'recapBySales' => $recapBySales,
            'filters' => $filters,
            'salesOptions' => $salesOptions,
            'hasAreas' => true,
        ]);
    }

    /**
     * Detail order Sales (hanya di area ASM).
     */
    public function show(Request $request, Order $order): View
    {
        $this->ensureInAsmArea($request->user(), $order);

        $order->load(Order::DETAIL_RELATIONS);

        return view('asm.order-recap.show', ['order' => $order]);
    }

    /**
     * Validasi (verifikasi) order Sales.
     */
    public function verify(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();
        $this->ensureInAsmArea($user, $order);

        $this->service->verify($order, $user);
        $this->approvalInbox->forgetMenuCount($user);

        $backRoute = $request->query('from') === 'approval'
            ? route('asm.approval.index')
            : route('asm.order-recap.show', $order);

        return redirect($backRoute)
            ->with('success', "Order {$order->number} berhasil divalidasi. Stok sudah dikurangi.");
    }

    /**
     * Tolak order Sales.
     */
    public function reject(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();
        $this->ensureInAsmArea($user, $order);

        $data = $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ], [
            'note.required' => 'Alasan penolakan wajib diisi.',
            'note.max' => 'Alasan penolakan maksimal 500 karakter.',
        ]);

        $this->service->reject($order, $user, $data['note']);
        $this->approvalInbox->forgetMenuCount($user);

        $backRoute = $request->query('from') === 'approval'
            ? route('asm.approval.index')
            : route('asm.order-recap.show', $order);

        return redirect($backRoute)
            ->with('success', "Order {$order->number} ditolak.");
    }

    /**
     * Validasi massal order yang dicentang.
     */
    public function verifyBulk(Request $request): RedirectResponse
    {
        $user = $request->user();
        $scope = AsmScope::for($user);
        $areaIds = $scope->areaIds();

        $data = $request->validate([
            'orders' => ['required', 'array', 'min:1'],
            'orders.*' => ['required', 'integer'],
        ], [
            'orders.required' => 'Pilih minimal satu order.',
            'orders.min' => 'Pilih minimal satu order.',
        ]);

        $orderIds = array_map('intval', $data['orders']);

        // Ambil order yang bisa divalidasi (menunggu_verifikasi, Sales, di area ASM)
        $orders = Order::query()
            ->whereIn('id', $orderIds)
            ->forArea($areaIds)
            ->where('status', OrderStatus::MenungguVerifikasi)
            ->whereHas('creator', fn ($q) => $q->where('role', User::ROLE_SALES))
            ->get();

        $success = 0;
        $skipped = count($orderIds) - $orders->count();

        foreach ($orders as $order) {
            try {
                $this->service->verify($order, $user);
                $success++;
            } catch (\Exception $e) {
                $skipped++;
                // Lewati order yang gagal (mis. stok kurang)
            }
        }

        $message = "{$success} order berhasil divalidasi.";
        if ($skipped > 0) {
            $message .= " {$skipped} order dilewati (sudah diproses atau stok tidak cukup).";
        }

        $this->approvalInbox->forgetMenuCount($user);

        return redirect()
            ->route('asm.order-recap.index', $request->only(['dari', 'sampai', 'status', 'sales', 'q']))
            ->with('success', $message);
    }

    // ------------------------------------------------------------------

    /**
     * Pastikan order di area ASM dan dibuat Sales.
     */
    private function ensureInAsmArea(User $asm, Order $order): void
    {
        $scope = AsmScope::for($asm);
        
        abort_unless($scope->owns($order->area_id), 404);
        
        // Hanya order Sales (bukan ASM)
        $creator = $order->creator ?? User::withTrashed()->find($order->created_by);
        abort_unless($creator && $creator->role === User::ROLE_SALES, 404);
    }

    /**
     * @return array{dari: string, sampai: string, status: string, sales: int, q: string}
     */
    private function filters(Request $request): array
    {
        $get = fn (string $key) => is_string($v = $request->query($key)) ? trim($v) : '';
        
        $today = CarbonImmutable::now(Order::TIMEZONE)->toDateString();

        return [
            'dari' => $this->validDate($get('dari')) ?: $today,
            'sampai' => $this->validDate($get('sampai')) ?: $today,
            'status' => in_array($get('status'), OrderStatus::values(), true) ? $get('status') : OrderStatus::MenungguVerifikasi->value,
            'sales' => ctype_digit($get('sales')) ? (int) $get('sales') : 0,
            'q' => Str::limit($get('q'), 100, ''),
        ];
    }

    private function validDate(string $value): ?string
    {
        try {
            return CarbonImmutable::parse($value)->toDateString();
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function dateRange(string $from, string $to): array
    {
        // Pastikan dari <= sampai
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }
}
