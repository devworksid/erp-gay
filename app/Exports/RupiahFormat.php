<?php

namespace App\Exports;

/** Format angka Rupiah di Excel: "Rp 1.250.000" (pemisah ribuan mengikuti locale Excel). */
final class RupiahFormat
{
    public const FORMAT = '"Rp "#,##0';
}
