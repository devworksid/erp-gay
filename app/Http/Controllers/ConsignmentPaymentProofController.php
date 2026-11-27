<?php

namespace App\Http\Controllers;

use App\Models\ConsignmentPayment;
use App\Services\ConsignmentService;
use App\Support\AsmScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bukti pembayaran konsinyasi dari disk privat. Dipakai semua role (route di luar grup role).
 * Boleh: pencatat pembayaran, ASM yang memegang area pembayaran, dan master. Lainnya -> 403.
 */
class ConsignmentPaymentProofController extends Controller
{
    public function show(Request $request, ConsignmentPayment $payment): StreamedResponse
    {
        $user = $request->user();

        $allowed = $user->isMaster()
            || (int) $payment->created_by === (int) $user->id
            || ($user->isAsm() && AsmScope::for($user)->owns($payment->area_id));
        abort_unless($allowed, 403);

        $disk = Storage::disk(ConsignmentService::disk());
        abort_unless($payment->proof_path && $disk->exists($payment->proof_path), 404);

        return $disk->response($payment->proof_path, basename($payment->proof_path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
