<?php

namespace App\Http\Controllers\Bpbd;

use App\Http\Controllers\Controller;
use App\Models\InspeksiLapangan;
use App\Models\PenetapanBantuan;
use App\Support\PdfHasilVerifikasi;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

// PBI-29: petugas BPBD mengunduh hasil verifikasi pengiriman dalam bentuk PDF
// untuk disimpan sebagai dokumen administrasi. Hanya untuk pengiriman terverifikasi (PBI-28).
class UnduhHasilVerifikasiController extends Controller
{
    public function unduh(Request $request, PenetapanBantuan $penetapan): Response
    {
        // Sama dengan halaman detail PBI-28: yang belum diverifikasi atau dibatalkan tidak punya dokumen.
        abort_unless(in_array($penetapan->status_bantuan, PengirimanTerverifikasiController::STATUS_TERVERIFIKASI, true), 404);

        $penetapan->load(['laporan.user', 'laporan.logStatus']);

        $inspeksi = InspeksiLapangan::where('penetapan_id', $penetapan->id)
            ->latest('diperiksa_at')
            ->first();

        $isiPdf = (new PdfHasilVerifikasi($penetapan, $inspeksi, $request->user()->name))->buat();

        return response($isiPdf, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . PdfHasilVerifikasi::namaFile($penetapan) . '"',
            'Content-Length'      => (string) strlen($isiPdf),
            'Cache-Control'       => 'private, no-store',
        ]);
    }
}