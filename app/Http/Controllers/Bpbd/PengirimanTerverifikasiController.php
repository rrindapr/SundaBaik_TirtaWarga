<?php

namespace App\Http\Controllers\Bpbd;

use App\Http\Controllers\Controller;
use App\Models\InspeksiLapangan;
use App\Models\PenetapanBantuan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

// PBI-28: petugas BPBD melihat daftar dan detail pengiriman bantuan yang sudah diverifikasi,
// agar dokumentasi verifikasi (PBI-25, PBI-27) mudah diperiksa.
// Halaman ini hanya membaca data; tidak ada status yang diubah dari sini.
class PengirimanTerverifikasiController extends Controller
{
    // Pengiriman dianggap terverifikasi bila status bantuan sudah melewati verifikasi (PBI-25).
    // "Dibatalkan" tidak ikut karena bantuannya tidak jadi dikirim.
    public const STATUS_TERVERIFIKASI = ['Dalam Pengiriman', 'Selesai'];

    public function index(Request $request): View
    {
        // Filter status: hanya nilai yang dikenal yang dipakai, selain itu dianggap "Semua".
        $statusDipilih = $request->query('status');
        if (! in_array($statusDipilih, self::STATUS_TERVERIFIKASI, true)) {
            $statusDipilih = null;
        }

        // Pencarian berdasarkan nomor surat tugas, ID laporan, alamat wilayah, atau petugas verifikasi.
        $cari = trim((string) $request->query('cari', ''));

        $daftarPengiriman = $this->queryTerverifikasi()
            ->with('laporan.user')
            ->when($statusDipilih, fn (Builder $q) => $q->where('status_bantuan', $statusDipilih))
            ->when($cari !== '', function (Builder $q) use ($cari) {
                $q->where(function (Builder $q) use ($cari) {
                    $q->where('nomor_surat_tugas', 'like', "%{$cari}%")
                        ->orWhere('petugas_verifikasi', 'like', "%{$cari}%")
                        ->orWhereHas('laporan', function (Builder $laporan) use ($cari) {
                            $laporan->where('kode', 'like', "%{$cari}%")
                                ->orWhere('alamat', 'like', "%{$cari}%");
                        });
                });
            })
            // Verifikasi terbaru di atas.
            ->orderByDesc('diverifikasi_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        // Jumlah pengiriman per status untuk tab filter.
        $jumlahPerStatus = $this->queryTerverifikasi()
            ->selectRaw('status_bantuan, COUNT(*) as total')
            ->groupBy('status_bantuan')
            ->pluck('total', 'status_bantuan');

        return view('bpbd.pengiriman.index', [
            'daftarPengiriman' => $daftarPengiriman,
            'jumlahPerStatus'  => $jumlahPerStatus,
            'totalSemua'       => (int) $jumlahPerStatus->sum(),
            'statusDipilih'    => $statusDipilih,
            'cari'             => $cari,
            'daftarStatus'     => self::STATUS_TERVERIFIKASI,
        ]);
    }

    public function show(PenetapanBantuan $penetapan): View
    {
        // Penetapan yang belum diverifikasi atau dibatalkan tidak punya dokumentasi pengiriman.
        abort_unless(in_array($penetapan->status_bantuan, self::STATUS_TERVERIFIKASI, true), 404);

        $penetapan->load(['laporan.user', 'laporan.logStatus']);
        $laporan = $penetapan->laporan;

        // Hasil pengecekan lapangan (PBI-31) yang dilakukan dengan surat tugas ini, jika sudah ada.
        $inspeksi = InspeksiLapangan::where('penetapan_id', $penetapan->id)
            ->latest('diperiksa_at')
            ->first();

        // Waktu bantuan selesai disalurkan (PBI-32). Data lama tanpa selesai_at memakai updated_at penetapan.
        $waktuSelesai = $penetapan->status_bantuan === 'Selesai'
            ? ($laporan?->selesai_at ?? $penetapan->updated_at)
            : null;

        return view('bpbd.pengiriman.show', [
            'penetapan'    => $penetapan,
            'laporan'      => $laporan,
            'inspeksi'     => $inspeksi,
            'jadwal'       => Carbon::parse($penetapan->jadwal_distribusi),
            'waktuSelesai' => $waktuSelesai,
        ]);
    }

    private function queryTerverifikasi(): Builder
    {
        return PenetapanBantuan::query()->whereIn('status_bantuan', self::STATUS_TERVERIFIKASI);
    }
}