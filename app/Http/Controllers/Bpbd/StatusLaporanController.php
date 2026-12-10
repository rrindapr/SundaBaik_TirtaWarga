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
     * PBI-33: mengubah status laporan oleh petugas BPBD.
     * Perubahan hanya diterima jika sesuai urutan Menunggu → Diverifikasi → Selesai.
     * PBI-32: status Selesai hanya bisa ditandai dari halaman penyaluran (PenyelesaianBantuanController),
     * supaya status penetapan bantuan ikut berubah.
     * Baris laporan dikunci (lockForUpdate) agar dua permintaan bersamaan tidak saling menimpa.
     */
    public function update(Request $request, LaporanPaceklik $laporan): JsonResponse
    {
        $validated = $request->validate([
            'status_baru' => 'required|integer|between:1,3',
        ]);

        if ((int) $validated['status_baru'] === LaporanPaceklik::STATUS_SELESAI) {
            return response()->json([
                'success'      => false,
                'message'      => 'Laporan hanya dapat ditandai Selesai dari menu penyaluran bantuan setelah bantuan tersalurkan.',
                'kode_laporan' => $laporan->kode,
            ], 422);
        }

        try {
            $laporan = DB::transaction(function () use ($laporan, $validated) {
                $terkunci = LaporanPaceklik::whereKey($laporan->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $terkunci->ubahStatus((int) $validated['status_baru']);

                return $terkunci;
            });
        } catch (StatusLaporanTidakValidException $e) {
            return response()->json([
                'success'      => false,
                'message'      => $e->getMessage(),
                'kode_laporan' => $laporan->kode,
            ], 422);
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
}