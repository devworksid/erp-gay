<?php

namespace App\View\Components;

use Illuminate\View\View;

/**
 * Layout panel Logistik (<x-logistik-layout>). Props sama dengan <x-master-layout>: title, breadcrumbs, flash.
 * Tampilan dari layouts/logistik.blade.php -> layouts/panel.blade.php (kerangka bersama).
 */
class LogistikLayout extends MasterLayout
{
    public function render(): View
    {
        return view('layouts.logistik');
    }
}
