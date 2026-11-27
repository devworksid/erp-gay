<?php

namespace Database\Seeders;

use App\Models\AsmAreaRotation;
use App\Models\LeaveRequest;
use App\Models\Product;
use App\Models\User;
use App\Services\ApprovalInboxService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Contoh isi kotak masuk Approval. Tidak dipanggil DatabaseSeeder:
 *   php artisan db:seed --class=ApprovalDemoSeeder
 *
 * - 3 akun Sales menunggu (dibuat ASM yang ada, data lengkap, password "password")
 * - 3 SKU menunggu (dibuat user Logistik yang ada)
 * - 2 cuti/izin menunggu milik ASM
 *
 * Butuh minimal satu ASM dan satu Logistik aktif. Aman dijalankan ulang: data yang sama
 * diperbarui (bukan digandakan); yang sudah diputuskan dikembalikan ke "menunggu".
 */
class ApprovalDemoSeeder extends Seeder
{
    private const TZ = 'Asia/Jakarta';

    public function run(): void
    {
        $asms = User::query()->operational()->where('role', User::ROLE_ASM)->orderBy('id')->get();
        $logistik = User::query()->operational()->where('role', User::ROLE_LOGISTIK)->orderBy('id')->first();

        if ($asms->isEmpty() || ! $logistik) {
            $this->command?->warn('Butuh minimal satu akun ASM dan satu akun Logistik aktif. Tambahkan dulu lewat menu Pengguna.');

            return;
        }

        $today = CarbonImmutable::now(self::TZ)->startOfDay();
        $rotationArea = fn (User $asm) => $asm->area_id
            ?? AsmAreaRotation::query()->activeOn(AsmAreaRotation::today())->where('asm_id', $asm->id)->value('area_id');

        // ---- 3 akun Sales menunggu ----
        $sales = [
            ['Rina Kartika', 'sales.rina', 'Rina', '3516014403950001', '0291847561', 3],
            ['Fajar Hidayat', 'sales.fajar', 'Fajar', '3516021108930002', '0291847562', 2],
            ['Sinta Maharani', 'sales.sinta', 'Sinta', '3516035507970003', '0291847563', 1],
        ];
        foreach ($sales as $i => [$name, $username, $nickname, $nik, $bni, $daysAgo]) {
            $asm = $asms[$i % $asms->count()];
            $user = User::withTrashed()->updateOrCreate(['username' => $username], [
                'name' => $name,
                'nickname' => $nickname,
                'password' => Hash::make('password'),
                'role' => User::ROLE_SALES,
                'asm_id' => $asm->id,
                'area_id' => $rotationArea($asm),
                'phone' => '0812'.str_pad((string) (77700000 + $i * 913), 8, '0', STR_PAD_LEFT),
                'email' => $username.'@contoh.test',
                'nik' => $nik,
                'bni_account_number' => $bni,
                'position' => User::DEFAULT_POSITIONS[User::ROLE_SALES],
                'joined_at' => $today->addDays(3)->toDateString(),
                'is_active' => true,
                'approval_status' => User::APPROVAL_PENDING,
                'approved_by' => null,
                'approved_at' => null,
                'rejection_note' => null,
                'created_by' => $asm->id,
            ]);
            $user->restore();
            $user->forceFill(['created_at' => $today->subDays($daysAgo)->setTime(9, 15)->utc()])->save();
        }

        // ---- 3 SKU menunggu ----
        $products = [
            ['Kopi Susu 30 g', 'Minuman', 'renteng', 10, 2500, 20, 4],
            ['Keripik Singkong Pedas 150 g', 'Makanan Ringan', 'dus', 24, 9500, 10, 2],
            ['Kecap Manis 520 ml', 'Bumbu Dapur', 'botol', null, 21000, 12, 0],
        ];
        foreach ($products as [$name, $category, $unit, $content, $price, $min, $daysAgo]) {
            $product = Product::withTrashed()->firstOrNew(['name' => $name]);
            $product->forceFill([
                'category' => $category,
                'unit' => $unit,
                'unit_content' => $content,
                'selling_price' => $price,
                'min_stock' => $min,
                'description' => 'Pengajuan SKU contoh dari Logistik.',
                'is_active' => true,
                'approval_status' => 'pending',
                'approved_by' => null,
                'approved_at' => null,
                'rejection_note' => null,
                'created_by' => $logistik->id,
                'deleted_at' => null,
            ])->save();
            $product->forceFill(['created_at' => $today->subDays($daysAgo)->setTime(10, 30)->utc()])->save();
        }

        // ---- 2 cuti/izin ASM menunggu ----
        $leaves = [
            ['cuti', 7, 3, 'Cuti tahunan, acara keluarga di luar kota.'],
            ['izin', 2, 1, 'Mengurus perpanjangan SIM.'],
        ];
        foreach ($leaves as $i => [$type, $startIn, $days, $reason]) {
            $asm = $asms[$i % $asms->count()];
            $start = $today->addDays($startIn);
            LeaveRequest::updateOrCreate(
                ['user_id' => $asm->id, 'type' => $type, 'start_date' => $start->toDateString()],
                [
                    'end_date' => $start->addDays($days - 1)->toDateString(),
                    'reason' => $reason,
                    'status' => 'pending',
                    'approver_id' => null,
                    'decided_at' => null,
                    'rejection_note' => null,
                ],
            );
        }

        app(ApprovalInboxService::class)->forgetMenuCount();

        $this->command?->info('Contoh approval siap: 3 akun Sales, 3 SKU, dan 2 cuti/izin ASM menunggu (password Sales: password).');
    }
}
