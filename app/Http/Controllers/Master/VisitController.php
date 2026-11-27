<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Visit;
use Illuminate\View\View;

/**
 * Detail kunjungan untuk master (READ-ONLY). Tampilan memakai partial bersama visits._detail
 * (sama dengan detail kunjungan ASM). Foto lewat route visits.* (VisitPolicy mengizinkan master).
 */
class VisitController extends Controller
{
    /** Kolom & relasi yang dibutuhkan partial detail (dipakai juga oleh Asm\VisitController). */
    public const DETAIL_RELATIONS = [
        'outlet:id,code,name,address,latitude,longitude,deleted_at',
        'user:id,name,username,role,deleted_at',
        'area:id,name',
        'task:id,task_date,sequence,status,notes',
        'photos',
        'orders:id,visit_id,created_by,number,total,status',
        'consignmentDocuments:id,visit_id,created_by,number,type,total,status,document_date',
        'consignmentPayments:id,visit_id,created_by,number,amount,method,status',
    ];

    public function show(Visit $visit): View
    {
        $visit->load(self::DETAIL_RELATIONS);

        return view('master.visits.show', [
            'visit'   => $visit,
            'backUrl' => route('master.outlets.show', $visit->outlet_id),
        ]);
    }
}
