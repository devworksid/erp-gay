<?php

namespace App\Http\Controllers;

use App\Models\Visit;
use App\Models\VisitPhoto;
use App\Services\VisitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Foto kunjungan dari disk privat. Dipakai semua role (route di luar grup role), izin lewat
 * VisitPolicy::view: pemilik kunjungan, ASM atasannya, dan master. Lainnya -> 403.
 */
class VisitPhotoController extends Controller
{
    public function checkIn(Request $request, Visit $visit): StreamedResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $visit), 403);

        return $this->stream($visit->check_in_photo_path);
    }

    public function photo(Request $request, VisitPhoto $photo): StreamedResponse
    {
        $photo->loadMissing('visit');
        abort_unless($photo->visit && Gate::forUser($request->user())->allows('view', $photo->visit), 403);

        return $this->stream($photo->path);
    }

    private function stream(?string $path): StreamedResponse
    {
        $disk = Storage::disk(VisitService::disk());
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, basename($path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
