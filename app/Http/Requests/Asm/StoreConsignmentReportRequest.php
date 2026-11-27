<?php

namespace App\Http\Requests\Asm;

/**
 * Simpan lapor terjual konsinyasi. items = [product_id => qty].
 * Batas qty (<= stok konsinyasi tersedia) dan kunjungan diperiksa di ConsignmentService.
 */
class StoreConsignmentReportRequest extends StoreConsignmentRequest
{
}
