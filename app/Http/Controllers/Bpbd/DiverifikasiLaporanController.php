<?php

namespace App\Http\Controllers\Bpbd;

use App\Exceptions\StatusLaporanTidakValidException;
use App\Http\Controllers\Controller;
use App\Models\InspeksiLapangan;
use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// PBI-31: petugas BPBD mengisi hasil pengecekan lapangan, lalu menandai laporan Diverifikasi.
// Hanya berlaku setelah bantuan terverifikasi (PBI-25). Perubahan tetap lewat ubahStatus()
// sehingga aturan urutan PBI-33 dan log PBI-34 berlaku.
class DiverifikasiLaporanController extends Controller
{
    public function store(Request $request, PenetapanBantuan $penetapan): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'kondisi_akses'    => ['required', Rule::in(InspeksiLapangan::KONDISI_AKSES)],
            'alamat_sesuai'    => 'required|boolean',
            'jumlah_kk_sesuai' => 'required|boolean',
            'catatan'          => 'required|string|min:10|max:1000',
            'konfirmasi'       => 'required|accepted',
        ], [
            'kondisi_akses.required'    => 'Kondisi akses jalan wajib dipilih.',
            'kondisi_akses.in'          => 'Kondisi akses jalan tidak valid.',
            'alamat_sesuai.required'    => 'Jawab apakah alamat sesuai dengan laporan.',
            'jumlah_kk_sesuai.required' => 'Jawab apakah jumlah KK sesuai dengan laporan.',
            'catatan.required'          => 'Catatan pengecekan wajib diisi.',
            'catatan.min'               => 'Catatan pengecekan minimal 10 karakter.',
            'konfirmasi.required'       => 'Penandaan belum dikonfirmasi. Centang pernyataan terlebih dahulu.',
            'konfirmasi.accepted'       => 'Penandaan belum dikonfirmasi. Centang pernyataan terlebih dahulu.',
        ]);

        if ($penetapan->status_bantuan !== 'Dalam Pengiriman') {
            $pesanStatus = match ($penetapan->status_bantuan) {
                'Aktif'      => 'Bantuan wilayah ini belum diverifikasi. Verifikasi bantuan terlebih dahulu sebelum pengecekan lapangan.',
                'Selesai'    => 'Bantuan wilayah ini sudah selesai disalurkan, sehingga status laporan tidak dapat ditandai lagi.',
                'Dibatalkan' => 'Penetapan bantuan yang dibatalkan tidak dapat digunakan untuk menandai laporan.',
                default      => 'Status penetapan bantuan tidak sesuai untuk menandai laporan.',
            };

            return $this->gagal($request, $penetapan, $pesanStatus, 422);
        }

        $penetapan->load('laporan');
        $laporanId = $penetapan->laporan_id;
        $petugas = $request->user()->name;
        $catatan = trim($validated['catatan']);

        try {
            DB::transaction(function () use ($penetapan, $laporanId, $validated, $petugas, $catatan) {
                // Kunci baris laporan agar tidak bentrok dengan permintaan perubahan status lain (PBI-33).
                $laporan = LaporanPaceklik::whereKey($laporanId)->lockForUpdate()->firstOrFail();

                if ((int) $laporan->status !== LaporanPaceklik::STATUS_MENUNGGU) {
                    throw new StatusLaporanTidakValidException(
                        'Laporan ' . $laporan->kode . ' sudah berstatus '
                        . LaporanPaceklik::STATUS_LABELS[(int) $laporan->status]
                        . ' dan tidak dapat diperiksa lagi.'
                    );
                }

                if (InspeksiLapangan::where('laporan_id', $laporanId)->exists()) {
                    throw new StatusLaporanTidakValidException(
                        'Pengecekan lapangan untuk laporan ' . $laporan->kode . ' sudah tercatat.'
                    );
                }

                InspeksiLapangan::create([
                    'laporan_id'       => $laporanId,
                    'penetapan_id'     => $penetapan->id,
                    'kondisi_akses'    => $validated['kondisi_akses'],
                    'alamat_sesuai'    => (bool) $validated['alamat_sesuai'],
                    'jumlah_kk_sesuai' => (bool) $validated['jumlah_kk_sesuai'],
                    'catatan'          => $catatan,
                    'petugas'          => $petugas,
                    'diperiksa_at'     => now(),
                ]);

                // Keterangan ini tampil di riwayat status yang dilihat Ketua RT (PBI-34, PBI-35).
                $laporan->keteranganStatus = 'Diverifikasi setelah pengecekan lapangan ('
                    . $penetapan->nomor_surat_tugas . '): '
                    . $validated['kondisi_akses'] . '. ' . $catatan;
                $laporan->ubahStatus(LaporanPaceklik::STATUS_DIVERIFIKASI);
            });
        } catch (StatusLaporanTidakValidException $e) {
            return $this->gagal($request, $penetapan, $e->getMessage(), 422);
        } catch (Exception $e) {
            report($e);

            return $this->gagal(
                $request,
                $penetapan,
                'Terjadi kesalahan sistem saat menyimpan pengecekan lapangan.',
                500
            );
        }

        $laporan = $penetapan->laporan()->first();
        $pesanSukses = 'Pengecekan lapangan untuk laporan ' . $laporan->kode . ' tersimpan dan laporan ditandai Diverifikasi.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $pesanSukses,
                'data'    => [
                    'laporan_id'   => $laporan->id,
                    'kode_laporan' => $laporan->kode,
                    'status'       => $laporan->status,
                    'status_label' => LaporanPaceklik::STATUS_LABELS[$laporan->status],
                ],
            ], 200);
        }

        return redirect()
            ->route('bpbd.penetapan.show', $penetapan)
            ->with('diverifikasi_laporan_sukses', $pesanSukses);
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
            ->with('diverifikasi_laporan_gagal', $pesan);
    }
}