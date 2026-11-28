<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Concerns\ManagesOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\UpdateAppSettingsRequest;
use App\Http\Requests\Master\UpdateAttendanceSettingsRequest;
use App\Http\Requests\Master\UpdateMasterProfileRequest;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Profil akun master sendiri (menggantikan halaman /profile bawaan Breeze untuk master).
 */
class ProfileController extends Controller
{
    // Info login sebelumnya, ganti password & keluar dari perangkat lain (sama di semua panel).
    use ManagesOwnAccount;

    protected function profileRoute(): string
    {
        return 'master.profile.edit';
    }

    public function edit(Request $request): View
    {
        $user = $request->user();
        [$previousAt, $previousIp] = $this->previousLogin($request);

        return view('master.profile.edit', [
            'user' => $user,
            'previousLoginAt' => $previousAt,
            'previousLoginIp' => $previousIp,
        ]);
    }

    public function update(UpdateMasterProfileRequest $request): RedirectResponse
    {
        // Hanya field tervalidasi (nama, panggilan, email, HP); username/role/status diabaikan.
        $request->user()->fill($request->validated())->save();

        return redirect()->route('master.profile.edit')->with('success', 'Profil berhasil diperbarui.');
    }

    /**
     * Identitas aplikasi (berlaku untuk seluruh pengguna). Logo disimpan di disk
     * 'public' folder branding/; logo lama dihapus saat diganti atau dihapus.
     */
    public function updateAppSettings(UpdateAppSettingsRequest $request, SettingService $settings): RedirectResponse
    {
        $values = $request->safe()->only(['app_name', 'company_name']);
        $oldLogo = $settings->get('app_logo_path');

        if ($request->hasFile('logo')) {
            $values['app_logo_path'] = $request->file('logo')->store('branding', 'public');
        } elseif ($request->boolean('remove_logo')) {
            $values['app_logo_path'] = null;
        }

        $settings->setMany($values);

        // Hapus file logo lama setelah pengaturan tersimpan.
        if (array_key_exists('app_logo_path', $values) && $oldLogo && $oldLogo !== $values['app_logo_path']) {
            Storage::disk('public')->delete($oldLogo);
        }

        return redirect()->route('master.profile.edit')->with('success', 'Identitas aplikasi berhasil diperbarui.');
    }

    /**
     * Update pengaturan absensi (jam masuk, toleransi, dan hari kerja).
     */
    public function updateAttendanceSettings(UpdateAttendanceSettingsRequest $request, SettingService $settings): RedirectResponse
    {
        $workDays = $request->validated('work_days');
        // Simpan sebagai comma-separated string, diurutkan
        sort($workDays);

        $settings->setMany([
            'attendance_start_time' => $request->validated('attendance_start_time'),
            'attendance_late_tolerance' => (string) $request->validated('attendance_late_tolerance'),
            'attendance_work_days' => implode(',', $workDays),
        ]);

        return redirect()->route('master.profile.edit')->with('success', 'Pengaturan absensi berhasil diperbarui.');
    }
}
