<?php

namespace App\Approvals;

use Carbon\CarbonInterface;

/**
 * Satu baris kotak masuk Approval, seragam untuk semua jenis pengajuan.
 */
final class ApprovalItem
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const STATUS_LABELS = [
        self::PENDING => 'Menunggu',
        self::APPROVED => 'Disetujui',
        self::REJECTED => 'Ditolak',
    ];

    public const STATUS_CLASSES = [
        self::PENDING => 'text-amber-700 dark:text-amber-400',
        self::APPROVED => 'text-emerald-700 dark:text-emerald-400',
        self::REJECTED => 'text-red-700 dark:text-red-400',
    ];

    public function __construct(
        public readonly int $id,
        public readonly string $type,
        public readonly string $typeLabel,
        public readonly string $title,
        public readonly string $summary,
        public readonly ?string $submitter,
        public readonly ?string $submitter_role,
        public readonly ?string $area,
        public readonly CarbonInterface $submitted_at,
        public readonly string $status,
        public readonly ?string $decided_by = null,
        public readonly ?CarbonInterface $decided_at = null,
        public readonly ?string $note = null,
    ) {}

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function statusClass(): string
    {
        return self::STATUS_CLASSES[$this->status] ?? '';
    }

    /** Kunci urut: menunggu = waktu pengajuan; sudah diputuskan = waktu keputusan. */
    public function sortTime(): CarbonInterface
    {
        return $this->isPending() ? $this->submitted_at : ($this->decided_at ?? $this->submitted_at);
    }
}
