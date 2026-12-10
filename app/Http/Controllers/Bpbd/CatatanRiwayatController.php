<?php

namespace App\Http\Controllers\Bpbd;

use App\Http\Controllers\Controller;
use App\Models\LogStatusLaporan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// PBI-36: petugas BPBD menambah, mengubah, atau menghapus catatan pada entri riwayat status
// supaya Ketua RT memahami kondisi di balik status tersebut (tampil di PBI-35).
// Status laporan dan keterangan otomatis TIDAK ikut berubah.
class CatatanRiwayatController extends Controller
{
    public function update(Request $request, LogStatusLaporan $riwayat): JsonResponse|RedirectResponse
    {
        // Error bag per entri, supaya pesan error muncul di form entri yang benar saja.
        $validated = $request->validateWithBag('catatan_' . $riwayat->id, [
            'catatan' => 'nullable|string|max:500',
        ], [
            'catatan.string' => 'Catatan harus berupa teks.',
            'catatan.max'    => 'Catatan maksimal 500 karakter.',
        ]);

        $catatan = trim(str_replace("\r\n", "\n", (string) ($validated['catatan'] ?? '')));
        $catatan = $catatan === '' ? null : $catatan;

        if ($catatan === $riwayat->catatan) {
            return $this->selesai($request, $riwayat, 'Tidak ada perubahan pada catatan.', 'catatan_gagal');
        }

        $sebelumnyaAda = $riwayat->catatan !== null;

        $riwayat->update([
            'catatan'           => $catatan,
            'catatan_oleh'      => $catatan === null ? null : $request->user()->name,
            'catatan_diubah_at' => $catatan === null ? null : now(),
        ]);

        $pesan = match (true) {
            $catatan === null => 'Catatan pada riwayat dihapus.',
            $sebelumnyaAda    => 'Catatan pada riwayat diperbarui.',
            default           => 'Catatan pada riwayat ditambahkan.',
        };

        return $this->selesai($request, $riwayat, $pesan, 'catatan_sukses');
    }

    private function selesai(Request $request, LogStatusLaporan $riwayat, string $pesan, string $kunci): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            $berhasil = $kunci === 'catatan_sukses';

            return response()->json([
                'success' => $berhasil,
                'message' => $pesan,
                'data'    => [
                    'riwayat_id'        => $riwayat->id,
                    'laporan_id'        => $riwayat->laporan_id,
                    'catatan'           => $riwayat->catatan,
                    'catatan_oleh'      => $riwayat->catatan_oleh,
                    'catatan_diubah_at' => $riwayat->catatan_diubah_at?->toIso8601String(),
                ],
            ], $berhasil ? 200 : 422);
        }

        return redirect()->back()->with($kunci, $pesan);
    }
}