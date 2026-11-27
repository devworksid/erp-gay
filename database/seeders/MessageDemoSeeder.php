<?php

namespace Database\Seeders;

use App\Enums\MessageCategory;
use App\Models\Message;
use App\Models\MessageThread;
use App\Models\MessageThreadRead;
use App\Models\User;
use App\Services\ApprovalInboxService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Contoh percakapan Message Box. Tidak dipanggil DatabaseSeeder:
 *   php artisan db:seed --class=MessageDemoSeeder
 *
 * 6 percakapan dengan ASM yang ada (semua kategori), 2–6 pesan bergantian master/ASM dalam
 * 10 hari terakhir, 2 selesai, 2 belum dibaca master, 1 ditautkan ke pengajuan approval
 * yang menunggu (bila ada). Aman dijalankan ulang: percakapan dengan subjek yang sama dilewati.
 */
class MessageDemoSeeder extends Seeder
{
    private const TZ = 'Asia/Jakarta';

    public function run(ApprovalInboxService $approvals): void
    {
        $master = User::query()->where('role', User::ROLE_MASTER)->orderBy('id')->first();
        $asms = User::query()->operational()->where('role', User::ROLE_ASM)->orderBy('id')->get();

        if (! $master || $asms->isEmpty()) {
            $this->command?->warn('Butuh minimal satu akun Master dan satu akun ASM aktif.');

            return;
        }

        $now = CarbonImmutable::now(self::TZ);
        $related = $this->firstPendingApproval($approvals);

        // [subjek, kategori, jumlah pesan, mulai (hari lalu), selesai?, belum dibaca master?, tautkan approval?]
        $threads = [
            ['Koreksi alamat Toko Sumber Rejeki', MessageCategory::PerubahanData, 4, 9, false, true, false],
            ['Pengajuan sales baru belum lengkap', MessageCategory::ApprovalTertahan, 3, 6, false, false, true],
            ['Revisi laporan kunjungan minggu lalu', MessageCategory::RevisiLaporan, 6, 8, true, false, false],
            ['Jadwal rapat evaluasi area', MessageCategory::Lainnya, 2, 3, false, true, false],
            ['Perubahan nomor WhatsApp pemilik outlet', MessageCategory::PerubahanData, 5, 10, true, false, false],
            ['Target kunjungan bulan depan', MessageCategory::Lainnya, 3, 1, false, false, false],
        ];
        $lines = [
            'master' => ['Mohon dicek kembali datanya ya.', 'Terima kasih, sudah kami terima. https://contoh.test/panduan-laporan', 'Baik, kami tunggu revisinya.', 'Sudah kami perbarui di sistem.'],
            'asm' => ["Siap, saya cek ke lapangan dulu.\nNanti saya kabari hasilnya.", 'Sudah saya perbaiki, mohon dicek.', 'Datanya sudah sesuai dengan kondisi toko.', 'Baik, terima kasih.'],
        ];

        $created = 0;
        foreach ($threads as $i => [$subject, $category, $count, $daysAgo, $closed, $unread, $linkApproval]) {
            if (MessageThread::query()->where('subject', $subject)->exists()) {
                continue;
            }
            $asm = $asms[$i % $asms->count()];
            $start = $now->subDays($daysAgo)->setTime(8 + $i, 15);
            // Belum dibaca master: pesan terakhir dari ASM (jumlah genap -> terakhir ASM).
            $count = $unread && $count % 2 === 1 ? $count + 1 : $count;
            $times = collect(range(0, $count - 1))->map(fn ($n) => $start->addHours($n * 7 + $n % 3));
            $times = $times->map(fn ($t) => $t->greaterThan($now) ? $now->subMinutes(5) : $t);

            $thread = MessageThread::create([
                'subject' => $subject,
                'category' => $category,
                'status' => $closed ? 'closed' : 'open',
                'created_by' => $master->id,
                'asm_id' => $asm->id,
                'related_type' => $linkApproval && $related ? $related->getMorphClass() : null,
                'related_id' => $linkApproval && $related ? $related->getKey() : null,
                'last_message_at' => $times->last()->utc(),
                'closed_by' => $closed ? $master->id : null,
                'closed_at' => $closed ? $times->last()->addHour()->utc() : null,
            ]);
            $thread->forceFill(['created_at' => $start->utc()])->save();

            foreach ($times as $n => $at) {
                $side = $n % 2 === 0 ? 'master' : 'asm';
                $message = new Message([
                    'thread_id' => $thread->id,
                    'user_id' => $side === 'master' ? $master->id : $asm->id,
                    'body' => $lines[$side][($n + $i) % count($lines[$side])],
                ]);
                $message->created_at = $at->utc();
                $message->updated_at = $at->utc();
                $message->save();
            }

            // Dibaca master sampai pesan terakhir, kecuali yang sengaja "belum dibaca".
            $readUntil = $unread ? $times[$count - 2] : $times->last();
            MessageThreadRead::updateOrCreate(['thread_id' => $thread->id, 'user_id' => $master->id], ['last_read_at' => $readUntil->utc()]);
            MessageThreadRead::updateOrCreate(['thread_id' => $thread->id, 'user_id' => $asm->id], ['last_read_at' => $times->last()->utc()]);
            $created++;
        }

        $this->command?->info("{$created} percakapan contoh dibuat.".($related ? '' : ' (Tidak ada pengajuan approval yang menunggu untuk ditautkan.)'));
    }

    private function firstPendingApproval(ApprovalInboxService $approvals): ?Model
    {
        foreach ($approvals->handlers() as $handler) {
            $model = $handler->pendingQuery()->setEagerLoads([])->first();
            if ($model) {
                return $model;
            }
        }

        return null;
    }
}
