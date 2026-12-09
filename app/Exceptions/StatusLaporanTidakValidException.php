<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * PBI-33: dilempar ketika perubahan status laporan melanggar urutan
 * Menunggu → Diverifikasi → Selesai (misalnya melompat, mundur, atau mengubah laporan yang sudah Selesai).
 */
class StatusLaporanTidakValidException extends RuntimeException
{
}