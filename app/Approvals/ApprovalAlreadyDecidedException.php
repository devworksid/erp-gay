<?php

namespace App\Approvals;

/**
 * Pengajuan sudah disetujui/ditolak sebelumnya (mis. oleh master lain di tab lain).
 */
class ApprovalAlreadyDecidedException extends ApprovalException
{
    public const MESSAGE = 'Pengajuan ini sudah diputuskan sebelumnya.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
