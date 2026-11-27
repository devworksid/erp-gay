<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Audit log keputusan approval (append-only, hanya created_at).
 * Dibuat oleh App\Services\ApprovalInboxService setiap kali pengajuan disetujui/ditolak.
 */
class ApprovalLog extends Model
{
    public const UPDATED_AT = null;

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const ACTIONS = [
        self::APPROVED => 'Disetujui',
        self::REJECTED => 'Ditolak',
    ];

    protected $fillable = ['type', 'subject_type', 'subject_id', 'action', 'note', 'actor_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
