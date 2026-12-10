<?php

namespace App\Http\Controllers\Bpbd;

use App\Http\Controllers\Controller;
use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// PBI-25: verifikasi bantuan pada wilayah terpilih melalui dialog konfirmasi oleh petugas BPBD.
// PBI-27: mencatat waktu verifikasi (diverifikasi_at) dan nama petugas verifikasi (petugas_verifikasi).
class VerifikasiBantuanController extends Controller
{
    public function store(Request $request, PenetapanBantuan $penetapan): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'konfirmasi'         => 'required|accepted',
            'laporan_id'         => 'nullable|integer',
            'catatan_verifikasi' => 'nullable|string|max:1000',
        ], [
            'konfirmasi.required' => 'Verifikasi belum dikonfirmasi. Centang pernyataan konfirmasi wilayah terlebih dahulu.',
            'konfirmasi.accepted' => 'Verifikasi belum dikonfirmasi. Centang pernyataan konfirmasi wilayah terlebih dahulu.',
        ]);

        // Pastikan wilayah (laporan_id) yang dikonfirmasi cocok dengan penetapan yang dipilih.
        if (isset($validated['laporan_id']) && (int) $validated['laporan_id'] !== (int) $penetapan->laporan_id) {
            return $this->gagal(
                $request,
                $penetapan,
                'Wilayah yang dipilih tidak sesuai dengan data penetapan bantuan.',
                422
            );
        }

        // Hanya penetapan berstatus Aktif yang bisa diverifikasi.
        if ($penetapan->status_bantuan !== 'Aktif') {
            $pesanStatus = match ($penetapan->status_bantuan) {
                'Dalam Pengiriman' => 'Bantuan pada wilayah ini sudah diverifikasi sebelumnya.',
                'Selesai'          => 'Bantuan pada wilayah ini sudah berstatus Selesai dan tidak perlu diverifikasi lagi.',
                'Dibatalkan'       => 'Penetapan bantuan yang dibatalkan tidak dapat diverifikasi.',
                default            => 'Status penetapan bantuan tidak dapat diverifikasi.',
            };

            return $this->gagal($request, $penetapan, $pesanStatus, 422);
        }

        $penetapan->load('laporan.user');
        $laporan = $penetapan->laporan;
        $catatanBaru = isset($validated['catatan_verifikasi'])
            ? trim((string) $validated['catatan_verifikasi'])
            : '';
        // PBI-27: waktu dan nama petugas verifikasi selalu diambil dari server dan akun BPBD yang login.
        $waktuVerifikasi = now();
        $petugasVerifikasi = $request->user()->name;

        try {
            DB::transaction(function () use ($penetapan, $laporan, $catatanBaru, $waktuVerifikasi, $petugasVerifikasi) {
                $penetapan->status_bantuan = 'Dalam Pengiriman';
                $penetapan->diverifikasi_at = $waktuVerifikasi;
                $penetapan->petugas_verifikasi = $petugasVerifikasi;
                if ($catatanBaru !== '') {
                    $penetapan->catatan_verifikasi = $catatanBaru;
                }
                $penetapan->save();

                // PBI-31: status laporan otomatis menjadi Diverifikasi (2) setelah bantuan diverifikasi.
                // Perubahan lewat ubahStatus() agar aturan urutan PBI-33 tetap berlaku, dan tercatat di log (PBI-34).
                if ($laporan && (int) $laporan->status === LaporanPaceklik::STATUS_MENUNGGU) {
                    $keteranganLog = 'Bantuan diverifikasi BPBD (' . $penetapan->nomor_surat_tugas . ')';
                    if ($catatanBaru !== '') {
                        $keteranganLog .= ' — ' . $catatanBaru;
                    }

                    $laporan->diverifikasi_at = $waktuVerifikasi;
                    $laporan->keteranganStatus = $keteranganLog;
                    $laporan->ubahStatus(LaporanPaceklik::STATUS_DIVERIFIKASI);
                }
            });
        } catch (Exception $e) {
            report($e);

            return $this->gagal(
                $request,
                $penetapan,
                'Terjadi kesalahan sistem saat memverifikasi bantuan.',
                500
            );
        }

        $penetapan->refresh()->load('laporan.user');
        $laporan = $penetapan->laporan;

        $dataBukti = [
            'penetapan_id'         => $penetapan->id,
            'nomor_surat_tugas'    => $penetapan->nomor_surat_tugas,
            'laporan_id'           => $penetapan->laporan_id,
            'kode_laporan'         => $laporan?->kode ?? '—',
            'alamat'               => $laporan?->alamat ?? '—',
            'jumlah_kk_terdampak'  => (int) ($laporan?->jumlah_kk_terdampak ?? 0),
            'pelapor'              => $laporan?->user?->name ?? 'Tidak diketahui',
            'alokasi_tangki_liter' => (int) $penetapan->alokasi_tangki_liter,
            'jadwal_distribusi'    => Carbon::parse($penetapan->jadwal_distribusi)->format('d/m/Y'),
            'petugas_verifikator'  => $penetapan->petugas_verifikasi,
            'petugas_verifikasi'   => $penetapan->petugas_verifikasi,
            'waktu_verifikasi'     => $penetapan->diverifikasi_at?->format('d/m/Y H.i') ?? $waktuVerifikasi->format('d/m/Y H.i'),
            'diverifikasi_at'      => $penetapan->diverifikasi_at?->toIso8601String() ?? $waktuVerifikasi->toIso8601String(),
            'status_bantuan'       => $penetapan->status_bantuan,
            'status_laporan'       => $laporan ? (LaporanPaceklik::STATUS_LABELS[$laporan->status] ?? 'Diverifikasi') : 'Diverifikasi',
            'catatan_verifikasi'   => $penetapan->catatan_verifikasi ?: 'Tidak ada catatan.',
        ];

        $pesanSukses = 'Bantuan untuk wilayah ' . $dataBukti['alamat'] . ' berhasil diverifikasi oleh ' . $dataBukti['petugas_verifikasi'] . '.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $pesanSukses,
                'data'    => $dataBukti,
            ], 200);
        }

        return redirect()
            ->route('bpbd.penetapan.show', $penetapan)
            ->with('verifikasi_sukses', $pesanSukses);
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
            ->with('verifikasi_gagal', $pesan);
    }
}