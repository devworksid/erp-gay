<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Detail order (role master, READ-ONLY). Tampilan bersama dengan ASM (partial orders._detail),
 * tanpa tombol batalkan.
 */
class OrderController extends Controller
{
    public function show(Request $request, Order $order): View
    {
        $order->load(Order::DETAIL_RELATIONS);

        // Kembali ke halaman asal (mis. detail outlet / produk / laporan) bila dari aplikasi ini.
        $previous = url()->previous();
        $backUrl = $previous !== $request->fullUrl() && str_starts_with($previous, url('/master'))
            ? $previous
            : route('master.outlets.show', $order->outlet_id);

        return view('master.orders.show', ['order' => $order, 'backUrl' => $backUrl]);
    }
}
