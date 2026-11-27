<?php

namespace App\Services;

use App\Approvals\Contracts\ApprovalHandler;
use App\Models\DailyTask;
use App\Models\Outlet;
use Illuminate\Database\Eloquent\Model;

/**
 * Item yang boleh ditautkan ke percakapan Message Box.
 *
 * Alias (dipakai di form/URL, bukan nama class): semua key handler di config/approvals.php
 * (mis. "product_sku", "stock_edit") + "outlet" + "daily_task". Di database disimpan sebagai
 * morph class biasa (related_type/related_id), jadi relasi related() tetap morphTo.
 */
class MessageRelatedResolver
{
    public function __construct(private readonly ApprovalInboxService $approvals) {}

    /** @return list<string> */
    public function aliases(): array
    {
        return [...array_keys($this->approvals->handlers()), 'outlet', 'daily_task'];
    }

    public function allowed(?string $alias): bool
    {
        return $alias !== null && in_array($alias, $this->aliases(), true);
    }

    /** Model untuk alias + id (jenis approval harus cocok, mis. edit stok bukan input). */
    public function resolve(?string $alias, int|string|null $id): ?Model
    {
        if (! $this->allowed($alias) || ! is_numeric($id)) {
            return null;
        }

        return match ($alias) {
            'outlet' => Outlet::query()->find($id),
            'daily_task' => DailyTask::query()->find($id),
            default => $this->approvals->handler($alias)->query()->find($id),
        };
    }

    /** Alias untuk model yang sudah tersimpan (kebalikan resolve). */
    public function aliasOf(Model $model): ?string
    {
        if ($model instanceof Outlet) {
            return 'outlet';
        }
        if ($model instanceof DailyTask) {
            return 'daily_task';
        }
        foreach ($this->approvals->handlers() as $key => $handler) {
            if ($handler->query()->getModel()::class === $model::class
                && $handler->query()->whereKey($model->getKey())->exists()) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Judul & link item terkait untuk ditampilkan.
     *
     * @return array{alias: string, title: string, url: ?string}|null
     */
    public function describe(?Model $model): ?array
    {
        if (! $model) {
            return null;
        }
        $alias = $this->aliasOf($model);
        if ($alias === null) {
            return null;
        }

        if ($model instanceof Outlet) {
            return ['alias' => $alias, 'title' => "Outlet {$model->code} · {$model->name}",
                'url' => $model->trashed() ? null : route('master.outlets.show', $model)];
        }
        if ($model instanceof DailyTask) {
            $model->loadMissing('outlet:id,name');
            $date = $model->task_date?->toDateString();

            return ['alias' => $alias, 'title' => 'Task harian '.$model->task_date?->locale('id')->isoFormat('D MMM YYYY').' · '.($model->outlet?->name ?? '-'),
                'url' => route('master.daily-tasks.index', array_filter(['date' => $date, 'area' => $model->area_id]))];
        }

        /** @var ApprovalHandler $handler */
        $handler = $this->approvals->handler($alias);
        $model->loadMissing($handler->with());
        $item = $handler->toItem($model);

        return ['alias' => $alias, 'title' => $handler->label().': '.$item->summary,
            'url' => route('master.approvals.show', [$alias, $model->getKey()])];
    }
}
