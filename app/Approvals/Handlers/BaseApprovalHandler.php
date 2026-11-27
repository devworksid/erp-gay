<?php

namespace App\Approvals\Handlers;

use App\Approvals\Contracts\ApprovalHandler;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Bantuan bersama untuk handler approval: pencarian LIKE, filter "pernah diputuskan
 * lewat Approval" (ada approval_logs), dan label role.
 */
abstract class BaseApprovalHandler implements ApprovalHandler
{
    public function detailData(Model $model): array
    {
        return [];
    }

    /** Default: pengaju tidak diketahui. Handler mengisi sesuai relasinya. */
    public function submitterUser(Model $model): ?User
    {
        return null;
    }

    /** Pola LIKE aman untuk teks cari. */
    protected function like(string $term): string
    {
        return '%'.addcslashes($term, '%_\\').'%';
    }

    protected function search(array $filters): string
    {
        return trim((string) ($filters['q'] ?? ''));
    }

    protected function area(array $filters): ?int
    {
        return isset($filters['area']) && $filters['area'] !== null ? (int) $filters['area'] : null;
    }

    /** Filter status riwayat: 'approved' / 'rejected' / null (keduanya). */
    protected function decidedStatus(array $filters): ?string
    {
        $status = $filters['status'] ?? null;

        return in_array($status, ['approved', 'rejected'], true) ? $status : null;
    }

    /**
     * Hanya subjek yang punya keputusan di approval_logs untuk jenis ini, supaya data
     * lama (mis. akun/produk yang langsung disetujui seeder) tidak masuk riwayat.
     */
    protected function whereDecidedHere(Builder $query): Builder
    {
        $model = $query->getModel();

        return $query->whereExists(fn (QueryBuilder $q) => $q->selectRaw('1')
            ->from('approval_logs')
            ->where('approval_logs.type', $this->key())
            ->where('approval_logs.subject_type', $model->getMorphClass())
            ->whereColumn('approval_logs.subject_id', $model->getQualifiedKeyName()));
    }

    protected static function roleLabel(?User $user): ?string
    {
        return $user ? (User::ROLES[$user->role] ?? $user->role) : null;
    }

    protected static function rupiah(int|float|null $amount): string
    {
        return 'Rp'.number_format((float) $amount, 0, ',', '.');
    }
}
