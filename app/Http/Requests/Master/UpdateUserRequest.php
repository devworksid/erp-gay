<?php

namespace App\Http\Requests\Master;

/**
 * Ubah akun oleh Master.
 *
 * Role sengaja TIDAK ada di aturan validasi: role dikunci supaya data Sales, ASM, dan
 * Logistik tidak tercampur. Input "role" yang ikut terkirim diabaikan karena controller
 * hanya memakai data hasil validasi.
 */
class UpdateUserRequest extends UserFormRequest
{
}
