<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serve file dari disk private dengan authorization check.
 */
class PrivateFileController extends Controller
{
    /**
     * Tampilkan file private. Hanya user yang login yang bisa akses.
     * Path harus dalam format yang aman (tidak boleh ../  atau path traversal).
     */
    public function show(Request $request): StreamedResponse
    {
        $path = $request->query('path');
        
        abort_unless(filled($path) && is_string($path), 404);
        abort_unless(Storage::disk('private')->exists($path), 404);
        
        // Cek authorization: hanya user yang login
        // Untuk authorization lebih spesifik (misal hanya pemilik file), 
        // bisa ditambahkan logika di sini atau di middleware terpisah
        abort_unless($request->user(), 403);
        
        $mimeType = Storage::disk('private')->mimeType($path);
        
        return Storage::disk('private')->response($path, null, [
            'Content-Type' => $mimeType,
        ]);
    }
}
