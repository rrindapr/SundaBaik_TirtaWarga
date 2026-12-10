<?php

namespace App\Http\Controllers\Bpbd;

use App\Exceptions\StatusLaporanTidakValidException;
use App\Http\Controllers\Controller;
use App\Models\LaporanPaceklik;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StatusLaporanController extends Controller
{
    /**
     * PBI-33 (revisi): urutan Menunggu → Diverifikasi → Selesai tetap dijaga oleh
     * LaporanPaceklik::ubahStatus(). Endpoint umum ini TIDAK lagi boleh menaikkan laporan
     * ke Diverifikasi maupun Selesai, karena keduanya punya alur sendiri di halaman penetapan:
     *  - Diverifikasi: PBI-31 (pengecekan lapangan + penandaan)
     *  - Selesai:      PBI-32 (penyaluran selesai)
     * Baris laporan dikunci (lockForUpdate) agar dua permintaan bersamaan tidak saling menimpa.
     */
    public function update(Request $request, LaporanPaceklik $laporan): JsonResponse
    {
        $validated = $request->validate([
            'status_baru' => 'required|integer|between:1,3',
        ]);

        $statusBaru = (int) $validated['status_baru'];

        if ($statusBaru === LaporanPaceklik::STATUS_DIVERIFIKASI) {
            return $this->tolak(
                'Laporan hanya dapat ditandai Diverifikasi dari halaman penetapan, setelah pengecekan lapangan dilakukan.',
                $laporan
            );
        }

        if ($statusBaru === LaporanPaceklik::STATUS_SELESAI) {
            return $this->tolak(
                'Laporan hanya dapat ditandai Selesai dari menu penyaluran bantuan setelah bantuan tersalurkan.',
                $laporan
            );
        }

        try {
            $laporan = DB::transaction(function () use ($laporan, $statusBaru) {
                $terkunci = LaporanPaceklik::whereKey($laporan->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $terkunci->ubahStatus($statusBaru);

                return $terkunci;
            });
        } catch (StatusLaporanTidakValidException $e) {
            return $this->tolak($e->getMessage(), $laporan);
        }

        return response()->json([
            'success' => true,
            'message' => 'Status laporan ' . $laporan->kode . ' diubah menjadi '
                . LaporanPaceklik::STATUS_LABELS[$laporan->status] . '.',
            'data'    => [
                'laporan_id'        => $laporan->id,
                'kode_laporan'      => $laporan->kode,
                'status'            => $laporan->status,
                'status_label'      => LaporanPaceklik::STATUS_LABELS[$laporan->status],
                'status_berikutnya' => $laporan->statusBerikutnya(),
            ],
        ]);
    }

    private function tolak(string $pesan, LaporanPaceklik $laporan): JsonResponse
    {
        return response()->json([
            'success'      => false,
            'message'      => $pesan,
            'kode_laporan' => $laporan->kode,
        ], 422);
    }
}