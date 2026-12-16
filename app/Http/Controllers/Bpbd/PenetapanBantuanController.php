<?php

namespace App\Http\Controllers\Bpbd;

use App\Http\Controllers\Controller;
use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class PenetapanBantuanController extends Controller
{
    // PBI-14: pilihan urutan Laporan Masuk. Tanpa pilihan, dipakai urutan bawaan (keparahan lalu terbaru).
    public const URUTAN_LAPORAN = [
        'kk_terbanyak' => 'Jumlah KK terdampak: terbanyak',
        'kk_tersedikit' => 'Jumlah KK terdampak: tersedikit',
    ];

    //tabel laporan masuk untuk BPBD
    public function index(Request $request): View
    {
        // PBI-14: nilai urutan yang tidak dikenal dianggap urutan bawaan.
        $urutan = $request->query('urutan');
        $urutan = is_string($urutan) && isset(self::URUTAN_LAPORAN[$urutan]) ? $urutan : null;

        // PBI-15: status yang tidak dikenal dianggap "Semua status".
        $status = $request->query('status');
        $statusDipilih = is_string($status) && isset(LaporanPaceklik::STATUS_LABELS[$status])
            ? (int) $status
            : null;

        $daftarLaporan = LaporanPaceklik::with(['user', 'penetapanAktif'])
            // PBI-15: saring berdasarkan status laporan (Menunggu / Diverifikasi / Selesai).
            ->when($statusDipilih, fn ($query) => $query->where('status', $statusDipilih))
            // PBI-14: urut jumlah KK terdampak dulu; urutan keparahan dan terbaru jadi pembeda bila jumlahnya sama.
            ->when($urutan, fn ($query) => $query->orderBy(
                'jumlah_kk_terdampak',
                $urutan === 'kk_terbanyak' ? 'desc' : 'asc'
            ))
            ->orderByRaw("
                CASE tingkat_keparahan
                    WHEN 'Kritis' THEN 1
                    WHEN 'Sedang' THEN 2
                    WHEN 'Rendah' THEN 3
                    ELSE 4
                END ASC
            ")
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $petugasAktif = $request->user()->name;
        $daftarUrutan = self::URUTAN_LAPORAN;

        // PBI-15: data untuk filter status dan pembeda "belum ada laporan sama sekali" vs "tidak ada yang cocok".
        $daftarStatus = LaporanPaceklik::STATUS_LABELS;
        $adaLaporan   = LaporanPaceklik::exists();

        return view('bpbd.laporan.index', compact(
            'daftarLaporan', 'petugasAktif', 'urutan', 'daftarUrutan',
            'daftarStatus', 'statusDipilih', 'adaLaporan'
        ));
    }

    //menetapkan wilayah sebagai penerima bantuan (Ditolak jika laporan sudah punya penetapan yang masih aktif)
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'laporan_id'           => 'required|integer|exists:laporan_paceklik,id',
            'alokasi_tangki_liter' => 'required|integer|min:1000',
            'jadwal_distribusi'    => 'required|date|after_or_equal:today',
            'catatan_verifikasi'   => 'nullable|string|max:1000',
            // PBI-21: kalau dikirim, petugas wajib sudah mencentang konfirmasi (true / 1 / "yes" / "on").
            'konfirmasi'           => 'sometimes|accepted',
        ], [
            'konfirmasi.accepted'  => 'Penetapan belum dikonfirmasi. Centang pernyataan konfirmasi terlebih dahulu.',
        ]);

        $laporan = LaporanPaceklik::findOrFail($validated['laporan_id']);
        
        // PBI-31: laporan yang sudah Diverifikasi atau Selesai tidak boleh ditetapkan lagi.
        if ((int) $laporan->status !== LaporanPaceklik::STATUS_MENUNGGU) {
            return response()->json([
                'success'      => false,
                'message'      => 'Permintaan ditolak! Laporan ini sudah berstatus '
                    . LaporanPaceklik::STATUS_LABELS[(int) $laporan->status] . ' dan tidak bisa ditetapkan lagi.',
                'kode_laporan' => $laporan->kode,
            ], 422);
        }

        $sudahDitetapkan = PenetapanBantuan::where('laporan_id', $laporan->id)
            ->where('status_bantuan', 'Aktif')
            ->exists();

        if ($sudahDitetapkan) {
            return response()->json([
                'success'      => false,
                'message'      => 'Permintaan ditolak! Wilayah RT ini sudah berstatus Aktif sebagai penerima bantuan.',
                'kode_laporan' => $laporan->kode,
            ], 422);
        }

        $nomorSurat = 'ST/BPBD/' . date('Ymd') . '/' . strtoupper(substr(uniqid(), -5));

        try {
            $penetapan = DB::transaction(function () use ($laporan, $validated, $nomorSurat, $request) {
                return PenetapanBantuan::create([
                    'laporan_id'           => $laporan->id,
                    'nomor_surat_tugas'    => $nomorSurat,
                    // nama petugas diambil dari akun BPBD yang login, bukan dari isian form
                    'petugas_bpbd'         => $request->user()->name,
                    'alokasi_tangki_liter' => $validated['alokasi_tangki_liter'],
                    'jadwal_distribusi'    => $validated['jadwal_distribusi'],
                    'catatan_verifikasi'   => $validated['catatan_verifikasi'] ?? null,
                    'status_bantuan'       => 'Aktif',
                ]);
            });
        } catch (Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan sistem saat menyimpan penetapan.',
            ], 500);
        }

        // perubahan status
        return response()->json([
            'success' => true,
            'message' => 'Wilayah berhasil ditetapkan sebagai penerima bantuan tangki air bersih.',
            'data'    => [
                'laporan_id'        => $laporan->id,
                'kode_laporan'      => $laporan->kode,
                'nomor_surat_tugas' => $penetapan->nomor_surat_tugas,
                'status_baru'       => 'Ditetapkan',
                // PBI-21: data bukti konfirmasi penetapan yang ditampilkan setelah berhasil disimpan
                'penetapan_id'         => $penetapan->id,
                'alamat'               => $laporan->alamat,
                'jumlah_kk_terdampak'  => $laporan->jumlah_kk_terdampak,
                'alokasi_tangki_liter' => (int) $penetapan->alokasi_tangki_liter,
                'jadwal_distribusi'    => date('d/m/Y', strtotime($penetapan->jadwal_distribusi)),
                'petugas_bpbd'         => $penetapan->petugas_bpbd,
                'tanggal_penetapan'    => $penetapan->created_at->format('d/m/Y H.i'),
                'detail_url'           => Route::has('bpbd.penetapan.show') ? route('bpbd.penetapan.show', $penetapan) : null,
            ],
        ], 201);
    }
}