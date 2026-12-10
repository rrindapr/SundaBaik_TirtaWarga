<?php

namespace App\Support;

use App\Models\LaporanPaceklik;
use App\Models\LogStatusLaporan;
use Illuminate\Support\Str;

class ReportNotificationMessage
{
    public static function build(LaporanPaceklik $report, LogStatusLaporan $log): array
    {
        $labels   = LaporanPaceklik::STATUS_LABELS;
        $newLabel = $labels[$log->status_baru] ?? 'Tidak diketahui';
        $oldLabel = $labels[$log->status_lama] ?? 'Tidak diketahui';
        $time     = ($log->created_at ?? now())->format('d/m/Y H.i');

        $title = match ($log->status_baru) {
            LaporanPaceklik::STATUS_DIVERIFIKASI => "Laporan {$report->kode} diverifikasi BPBD",
            LaporanPaceklik::STATUS_SELESAI      => "Bantuan untuk laporan {$report->kode} selesai disalurkan",
            default                              => "Status laporan {$report->kode} berubah menjadi {$newLabel}",
        };

        $message = match ($log->status_baru) {
            LaporanPaceklik::STATUS_DIVERIFIKASI =>
                "Laporan Anda untuk {$report->alamat} sudah diperiksa dan diverifikasi oleh BPBD pada {$time}.",
            LaporanPaceklik::STATUS_SELESAI =>
                "Penyaluran bantuan air bersih untuk {$report->alamat} telah selesai pada {$time}.",
            default =>
                "Status laporan Anda untuk {$report->alamat} berubah dari {$oldLabel} menjadi {$newLabel} pada {$time}.",
        };

        if ($log->petugas) {
            $message .= " Petugas: {$log->petugas}.";
        }

        if ($log->keterangan) {
            $message .= "\nKeterangan BPBD: {$log->keterangan}";
        }

        return [
            'title'   => Str::limit($title, 150, ''),
            'message' => $message,
        ];
    }
}