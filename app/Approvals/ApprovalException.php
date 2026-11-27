<?php

namespace App\Approvals;

use RuntimeException;

/**
 * Keputusan approval tidak bisa dijalankan (pesan untuk pengguna, ditampilkan sebagai flash
 * error di halaman tinjau). Transaksi keputusan dibatalkan seluruhnya.
 * Dilempar handler, mis. produk/outlet sudah dihapus saat akan disetujui.
 */
class ApprovalException extends RuntimeException {}
