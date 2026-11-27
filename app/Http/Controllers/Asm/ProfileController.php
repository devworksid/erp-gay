<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Concerns\ManagesOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Asm\UpdateAsmProfileRequest;
use App\Support\AsmScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Profil ASM sendiri. Pola sama dengan profil master, tanpa Identitas aplikasi & tanpa hapus akun.
 * Bisa diubah: nama panggilan, email, no HP, password. Selebihnya diatur Master (read-only).
 */
class ProfileController extends Controller
{
    // Info login sebelumnya, ganti password & keluar dari perangkat lain (sama di semua panel).
    use ManagesOwnAccount;

    protected function profileRoute(): string
    {
        return 'asm.profile.edit';
    }

    public function edit(Request $request): View
    {
        $user = $request->user();
        [$previousAt, $previousIp] = $this->previousLogin($request);

        return view('asm.profile.edit', [
            'user' => $user,
            'areaLabel' => AsmScope::for($user)->label(),
            'previousLoginAt' => $previousAt,
            'previousLoginIp' => $previousIp,
        ]);
    }

    public function update(UpdateAsmProfileRequest $request): RedirectResponse
    {
        // Hanya field tervalidasi (panggilan, email, HP); nama/username/jabatan/area diabaikan.
        $request->user()->fill($request->validated())->save();

        return redirect()->route('asm.profile.edit')->with('success', 'Profil berhasil diperbarui.');
    }
}
