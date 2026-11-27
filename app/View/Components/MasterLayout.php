<?php

namespace App\View\Components;

use App\Services\MasterDashboardService;
use Carbon\CarbonImmutable;
use Illuminate\View\Component;
use Illuminate\View\View;

class MasterLayout extends Component
{
    /** Tanggal hari ini (WIB) untuk top bar, mis. "Minggu, 8 November 2026". */
    public string $today;

    /**
     * @param  string  $title  Judul halaman (top bar mobile & <title>).
     * @param  list<array{label: string, url?: string|null}>  $breadcrumbs  Breadcrumb setelah "Master".
     *                                                                         Default: [judul halaman].
     * @param  bool  $flash  false = halaman menampilkan pesan flash sendiri (mis. di bawah header band).
     */
    public function __construct(
        public string $title = 'Dashboard',
        public array $breadcrumbs = [],
        public bool $flash = true,
    ) {
        if ($this->breadcrumbs === []) {
            $this->breadcrumbs = [['label' => $this->title]];
        }

        $this->today = CarbonImmutable::now(MasterDashboardService::TIMEZONE)
            ->locale('id')
            ->isoFormat('dddd, D MMMM YYYY');
    }

    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        return view('layouts.master');
    }
}
