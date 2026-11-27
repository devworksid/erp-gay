<?php

namespace App\View\Components;

use Illuminate\View\View;

/**
 * Layout panel ASM (<x-asm-layout>). Props sama dengan <x-master-layout>: title, breadcrumbs, flash.
 * Tampilan dari layouts/asm.blade.php -> layouts/panel.blade.php (kerangka bersama).
 */
class AsmLayout extends MasterLayout
{
    public function render(): View
    {
        return view('layouts.asm');
    }
}
