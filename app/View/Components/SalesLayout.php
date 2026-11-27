<?php

namespace App\View\Components;

use Illuminate\View\View;

/**
 * Layout panel Sales (<x-sales-layout>). Props sama dengan <x-master-layout>: title, breadcrumbs, flash.
 * Tampilan dari layouts/sales.blade.php -> layouts/panel.blade.php (kerangka bersama).
 */
class SalesLayout extends MasterLayout
{
    public function render(): View
    {
        return view('layouts.sales');
    }
}
