<?php

namespace App\Http\Controllers\Bpbd;

use App\Exceptions\StatusLaporanTidakValidException;
use App\Http\Controllers\Controller;
use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// PBI-32: petugas BPBD menandai bantuan selesai disalurkan setelah air sampai ke wilayah.
// Prasyarat: laporan sudah Diverifikasi melalui pengecekan lapangan (PBI-31).
// Laporan berubah menjadi Selesai (3) dan Ketua RT melihat langkah "Bantuan selesai" pada riwayatnya.
class PenyelesaianBantuanController extends Controller
{
    public function store(Request $request, PenetapanBantuan $penetapan): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'konfirmasi' => 'required|accepted',
        ], [
            'konfirmasi.required' => 'Penyelesaian belum dikonfirmasi. Centang pernyataan penyaluran terlebih dahulu.',
            'konfirmasi.accepted' => 'Penyelesaian belum dikonfirmasi. Centang pernyataan penyaluran terlebih dahulu.',
        ]);

        // Hanya bantuan yang sudah diverifikasi (Dalam Pengiriman) yang bisa ditandai selesai.
        if ($penetapan->status_bantuan !== 'Dalam Pengiriman') {
            $pesanStatus = match ($penetapan->status_bantuan) {
                'Aktif'      => 'Bantuan wilayah ini belum diverifikasi, sehingga belum bisa ditandai selesai.',
                'Selesai'    => 'Bantuan pada wilayah ini sudah berstatus Selesai.',
                'Dibatalkan' => 'Penetapan bantuan yang dibatalkan tidak dapat ditandai selesai.',
                default      => 'Status penetapan bantuan tidak dapat ditandai selesai.',
            };

            return $this->gagal($request, $penetapan, $pesanStatus, 422);
        }

        $penetapan->load('laporan.user');

        // PBI-32: pesan jelas bila pengecekan lapangan (PBI-31) belum dilakukan.
        if ((int) $penetapan->laporan?->status !== LaporanPaceklik::STATUS_DIVERIFIKASI) {
            return $this->gagal(
                $request,
                $penetapan,
                'Laporan ' . ($penetapan->laporan?->kode ?? '—')
                . ' belum Diverifikasi. Lakukan pengecekan lapangan dan tandai Diverifikasi sebelum menandai penyaluran selesai.',
                422
            );
        }

        $laporanId = $penetapan->laporan_id;

        try {
            // Penetapan dan laporan diubah dalam satu transaksi: jika salah satu gagal, keduanya dibatalkan.
            DB::transaction(function () use ($penetapan, $laporanId) {
                // Kunci baris laporan agar tidak bentrok dengan permintaan perubahan status lain.
                $laporan = LaporanPaceklik::whereKey($laporanId)->lockForUpdate()->firstOrFail();

                // ubahStatus() menjaga urutan PBI-33: hanya berhasil dari Diverifikasi ke Selesai.
                $laporan->keteranganStatus = 'Penyaluran bantuan selesai (' . $penetapan->nomor_surat_tugas . ')';
                $laporan->ubahStatus(LaporanPaceklik::STATUS_SELESAI);

                $penetapan->status_bantuan = 'Selesai';
                $penetapan->save();
            });
        } catch (StatusLaporanTidakValidException $e) {
            return $this->gagal($request, $penetapan, $e->getMessage(), 422);
        } catch (Exception $e) {
            report($e);

            return $this->gagal(
                $request,
                $penetapan,
                'Terjadi kesalahan sistem saat menandai bantuan selesai.',
                500
            );
        }

        $penetapan->refresh()->load('laporan.user');
        $laporan = $penetapan->laporan;
        $pesanSukses = 'Bantuan untuk wilayah ' . ($laporan->alamat ?? '—') . ' ditandai selesai disalurkan.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $pesanSukses,
                'data'    => [
                    'penetapan_id'   => $penetapan->id,
                    'laporan_id'     => $laporan->id,
                    'kode_laporan'   => $laporan->kode,
                    'status_bantuan' => $penetapan->status_bantuan,
                    'status'         => $laporan->status,
                    'status_label'   => LaporanPaceklik::STATUS_LABELS[$laporan->status],
                    'selesai_at'     => $laporan->selesai_at?->toIso8601String(),
                ],
            ], 200);
        }

        return redirect()
            ->route('bpbd.penetapan.show', $penetapan)
            ->with('penyelesaian_sukses', $pesanSukses);
    }

    private function gagal(
        Request $request,
        PenetapanBantuan $penetapan,
        string $pesan,
        int $statusCode
    ): JsonResponse|RedirectResponse {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => $pesan,
            ], $statusCode);
        }

        return redirect()
            ->route('bpbd.penetapan.show', $penetapan)
            ->with('penyelesaian_gagal', $pesan);
    }
}