<?php

namespace App\Http\Controllers\Bpbd;

use App\Http\Controllers\Controller;
use App\Models\PenetapanBantuan;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PengirimanTerverifikasiController extends Controller
{
    /**
     * PBI 28:
     * Menampilkan daftar pengiriman yang sudah diverifikasi.
     */
    public function index(Request $request): View
    {
        $cari = trim((string) $request->query('cari', ''));

        $query = PenetapanBantuan::with(['laporan.user'])
            ->whereNotNull('diverifikasi_at')
            ->whereIn('status_bantuan', [
                'Dalam Pengiriman',
                'Selesai',
            ]);

        // Fitur pencarian pengiriman.
        if ($cari !== '') {
            $query->where(function ($q) use ($cari) {
                $q->where('nomor_surat_tugas', 'like', "%{$cari}%")
                    ->orWhere('petugas_verifikasi', 'like', "%{$cari}%")
                    ->orWhereHas('laporan', function ($laporan) use ($cari) {
                        $laporan->where('kode', 'like', "%{$cari}%")
                            ->orWhere('alamat', 'like', "%{$cari}%");
                    });
            });
        }

        $daftarPengiriman = $query
            ->orderByDesc('diverifikasi_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('bpbd.pengiriman.index', compact(
            'daftarPengiriman',
            'cari'
        ));
    }

    /**
     * PBI 28:
     * Menampilkan detail pengiriman terverifikasi.
     */
    public function show(PenetapanBantuan $penetapan): View
    {
        // Hanya pengiriman yang sudah diverifikasi
        // yang dapat ditampilkan.
        abort_unless(
            $penetapan->diverifikasi_at !== null
            && in_array(
                $penetapan->status_bantuan,
                ['Dalam Pengiriman', 'Selesai'],
                true
            ),
            404
        );

        $penetapan->load(['laporan.user']);

        return view('bpbd.pengiriman.show', compact(
            'penetapan'
        ));
    }
}
