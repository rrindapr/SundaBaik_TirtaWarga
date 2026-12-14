<?php

namespace App\Http\Controllers\Bpbd;

use App\Http\Controllers\Controller;
use App\Models\PenetapanBantuan;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// PBI-24: mengubah atau membatalkan penetapan bantuan oleh petugas BPBD.
class KelolaPenetapanController extends Controller
{
    private const STATUS_BISA_DIKELOLA = ['Aktif', 'Dalam Pengiriman'];

    public function update(Request $request, PenetapanBantuan $penetapan): JsonResponse|RedirectResponse
    {
        if (! in_array($penetapan->status_bantuan, self::STATUS_BISA_DIKELOLA, true)) {
            $pesanStatus = match ($penetapan->status_bantuan) {
                'Selesai'    => 'Penetapan bantuan yang sudah Selesai tidak dapat diubah.',
                'Dibatalkan' => 'Penetapan bantuan yang sudah dibatalkan tidak dapat diubah.',
                default      => 'Status penetapan bantuan tidak dapat diubah.',
            };

            return $this->gagal($request, $penetapan, $pesanStatus, 422);
        }

        $validated = $request->validate([
            'alokasi_tangki_liter' => 'required|integer|min:1000',
            'jadwal_distribusi'    => 'required|date|after_or_equal:today',
            'catatan_verifikasi'   => 'nullable|string|max:1000',
        ], [
            'alokasi_tangki_liter.required'    => 'Alokasi air wajib dipilih.',
            'alokasi_tangki_liter.integer'     => 'Alokasi air harus berupa angka bulat.',
            'alokasi_tangki_liter.min'         => 'Alokasi air minimal 1.000 liter.',
            'jadwal_distribusi.required'       => 'Jadwal distribusi wajib diisi.',
            'jadwal_distribusi.date'           => 'Format jadwal distribusi tidak valid.',
            'jadwal_distribusi.after_or_equal' => 'Jadwal distribusi tidak boleh sebelum hari ini.',
            'catatan_verifikasi.max'           => 'Catatan verifikasi maksimal 1.000 karakter.',
        ]);

        $catatan = isset($validated['catatan_verifikasi'])
            ? trim((string) $validated['catatan_verifikasi'])
            : '';

        try {
            DB::transaction(function () use ($penetapan, $validated, $catatan) {
                $penetapan->alokasi_tangki_liter = (int) $validated['alokasi_tangki_liter'];
                $penetapan->jadwal_distribusi = $validated['jadwal_distribusi'];
                $penetapan->catatan_verifikasi = $catatan !== '' ? $catatan : null;
                $penetapan->save();
            });
        } catch (Exception $e) {
            report($e);

            return $this->gagal(
                $request,
                $penetapan,
                'Terjadi kesalahan sistem saat menyimpan perubahan penetapan.',
                500
            );
        }

        $penetapan->refresh();
        $pesanSukses = 'Data penetapan ' . $penetapan->nomor_surat_tugas . ' berhasil diperbarui.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $pesanSukses,
                'data'    => [
                    'penetapan_id'         => $penetapan->id,
                    'nomor_surat_tugas'    => $penetapan->nomor_surat_tugas,
                    'alokasi_tangki_liter' => (int) $penetapan->alokasi_tangki_liter,
                    'jadwal_distribusi'    => Carbon::parse($penetapan->jadwal_distribusi)->format('d/m/Y'),
                    'catatan_verifikasi'   => $penetapan->catatan_verifikasi ?: 'Tidak ada catatan.',
                    'status_bantuan'       => $penetapan->status_bantuan,
                    'diperbarui_oleh'      => $request->user()->name,
                    'updated_at'           => $penetapan->updated_at?->format('d/m/Y H.i'),
                ],
            ], 200);
        }

        return redirect()
            ->route('bpbd.penetapan.show', $penetapan)
            ->with('kelola_sukses', $pesanSukses);
    }

    public function cancel(Request $request, PenetapanBantuan $penetapan): JsonResponse|RedirectResponse
    {
        if (! in_array($penetapan->status_bantuan, self::STATUS_BISA_DIKELOLA, true)) {
            $pesanStatus = match ($penetapan->status_bantuan) {
                'Selesai'    => 'Penetapan bantuan yang sudah Selesai tidak dapat dibatalkan.',
                'Dibatalkan' => 'Penetapan bantuan ini sudah dibatalkan sebelumnya.',
                default      => 'Status penetapan bantuan tidak dapat dibatalkan.',
            };

            return $this->gagal($request, $penetapan, $pesanStatus, 422);
        }

        $validated = $request->validate([
            'alasan_pembatalan' => 'required|string|min:5|max:500',
            'konfirmasi_batal'  => 'required|accepted',
        ], [
            'alasan_pembatalan.required' => 'Alasan pembatalan wajib diisi.',
            'alasan_pembatalan.min'      => 'Alasan pembatalan minimal 5 karakter agar kondisi lapangan terdokumentasi.',
            'alasan_pembatalan.max'      => 'Alasan pembatalan maksimal 500 karakter.',
            'konfirmasi_batal.required'  => 'Pembatalan belum dikonfirmasi. Centang pernyataan konfirmasi terlebih dahulu.',
            'konfirmasi_batal.accepted'  => 'Pembatalan belum dikonfirmasi. Centang pernyataan konfirmasi terlebih dahulu.',
        ]);

        $alasan = trim((string) $validated['alasan_pembatalan']);
        $petugas = $request->user()->name;
        $waktuBatal = now();
        $statusSebelumnya = $penetapan->status_bantuan;

        $penetapan->load('laporan');
        $laporan = $penetapan->laporan;

        $entriPembatalan = '[Dibatalkan oleh ' . $petugas . ' pada ' . $waktuBatal->format('d/m/Y H.i') . ']: ' . $alasan;
        $catatanLama = trim((string) ($penetapan->catatan_verifikasi ?? ''));
        $catatanBaru = $catatanLama !== ''
            ? $catatanLama . "\n" . $entriPembatalan
            : $entriPembatalan;

        try {
            DB::transaction(function () use ($penetapan, $laporan, $catatanBaru, $statusSebelumnya, $alasan) {
                $penetapan->status_bantuan = 'Dibatalkan';
                $penetapan->catatan_verifikasi = $catatanBaru;
                $penetapan->save();

                // Jika pembatalan terjadi saat Dalam Pengiriman dan tidak ada penetapan aktif lain,
                // kembalikan status laporan ke Menunggu (1) agar tercatat di log_status_laporan (PBI-34).
                if ($statusSebelumnya === 'Dalam Pengiriman' && $laporan && (int) $laporan->status === 2) {
                    $adaPenetapanLainBerjalan = PenetapanBantuan::where('laporan_id', $laporan->id)
                        ->whereKeyNot($penetapan->id)
                        ->whereIn('status_bantuan', self::STATUS_BISA_DIKELOLA)
                        ->exists();

                    if (! $adaPenetapanLainBerjalan) {
                        $laporan->status = 1;
                        $laporan->keteranganStatus = 'Penetapan dibatalkan BPBD (' . $penetapan->nomor_surat_tugas . '): ' . $alasan;
                        $laporan->save();
                    }
                }
            });
        } catch (Exception $e) {
            report($e);

            return $this->gagal(
                $request,
                $penetapan,
                'Terjadi kesalahan sistem saat membatalkan penetapan bantuan.',
                500
            );
        }

        $penetapan->refresh();
        $pesanSukses = 'Penetapan ' . $penetapan->nomor_surat_tugas . ' berhasil dibatalkan.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $pesanSukses,
                'data'    => [
                    'penetapan_id'       => $penetapan->id,
                    'nomor_surat_tugas'  => $penetapan->nomor_surat_tugas,
                    'status_bantuan'     => $penetapan->status_bantuan,
                    'alasan_pembatalan'  => $alasan,
                    'dibatalkan_oleh'    => $petugas,
                    'waktu_pembatalan'   => $waktuBatal->format('d/m/Y H.i'),
                    'catatan_verifikasi' => $penetapan->catatan_verifikasi,
                ],
            ], 200);
        }

        return redirect()
            ->route('bpbd.penetapan.show', $penetapan)
            ->with('kelola_sukses', $pesanSukses);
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
            ->with('kelola_gagal', $pesan);
    }
}