<?php

namespace App\Http\Controllers\Bpbd;

use App\Http\Controllers\Controller;
use App\Models\PenetapanBantuan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

// PBI-30: petugas BPBD melihat rekap pengiriman per petugas dan per wilayah,
// agar total bantuan air yang tersalurkan dapat dipantau.
// Sumber data sama dengan PBI-28: hanya pengiriman terverifikasi (Dalam Pengiriman / Selesai).
class RekapPengirimanController extends Controller
{
    public function index(Request $request): View
    {
        // Filter periode berdasarkan tanggal verifikasi. Tanggal yang tidak valid diabaikan.
        $dari = $this->tanggal($request->query('dari'));
        $sampai = $this->tanggal($request->query('sampai'));
        if ($dari && $sampai && $dari->gt($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        $pengiriman = PenetapanBantuan::with('laporan.user')
            ->whereIn('status_bantuan', PengirimanTerverifikasiController::STATUS_TERVERIFIKASI)
            ->when($dari, fn ($q) => $q->where('diverifikasi_at', '>=', $dari->copy()->startOfDay()))
            ->when($sampai, fn ($q) => $q->where('diverifikasi_at', '<=', $sampai->copy()->endOfDay()))
            ->get();

        return view('bpbd.pengiriman.rekap', [
            'ringkasan'      => $this->ringkas($pengiriman),
            'rekapPetugas'   => $this->rekapPetugas($pengiriman),
            'rekapWilayah'   => $this->rekapWilayah($pengiriman),
            'dari'           => $dari?->toDateString(),
            'sampai'         => $sampai?->toDateString(),
            'adaFilter'      => $dari !== null || $sampai !== null,
        ]);
    }

    private function ringkas(Collection $pengiriman): array
    {
        $selesai = $pengiriman->where('status_bantuan', 'Selesai');
        $wilayah = $pengiriman->pluck('laporan')->filter()->unique('id');

        return [
            'pengiriman'         => $pengiriman->count(),
            'selesai'            => $selesai->count(),
            'dalam_pengiriman'   => $pengiriman->count() - $selesai->count(),
            'liter_tersalurkan'  => (int) $selesai->sum('alokasi_tangki_liter'),
            'liter_dikirim'      => (int) $pengiriman->where('status_bantuan', 'Dalam Pengiriman')->sum('alokasi_tangki_liter'),
            'liter_total'        => (int) $pengiriman->sum('alokasi_tangki_liter'),
            'wilayah'            => $wilayah->count(),
            'kk'                 => (int) $wilayah->sum('jumlah_kk_terdampak'),
            'petugas'            => $pengiriman->map(fn ($p) => $this->namaPetugas($p))->unique()->count(),
        ];
    }

    private function rekapPetugas(Collection $pengiriman): Collection
    {
        return $pengiriman
            ->groupBy(fn ($p) => $this->namaPetugas($p))
            ->map(fn (Collection $grup, string $petugas) => array_merge(
                ['petugas' => $petugas],
                $this->hitung($grup),
                ['wilayah' => $grup->pluck('laporan_id')->unique()->count()]
            ))
            ->sortByDesc(fn ($baris) => [$baris['liter_tersalurkan'], $baris['liter_total']])
            ->values();
    }

    private function rekapWilayah(Collection $pengiriman): Collection
    {
        return $pengiriman
            ->groupBy('laporan_id')
            ->map(function (Collection $grup) {
                $laporan = $grup->first()->laporan;

                return array_merge([
                    'kode'      => $laporan?->kode ?? '—',
                    'alamat'    => $laporan?->alamat ?? '—',
                    'pelapor'   => $laporan?->user?->name ?? 'Tidak diketahui',
                    'kk'        => (int) ($laporan?->jumlah_kk_terdampak ?? 0),
                    'petugas'   => $grup->map(fn ($p) => $this->namaPetugas($p))->unique()->sort()->values()->all(),
                ], $this->hitung($grup));
            })
            ->sortByDesc(fn ($baris) => [$baris['liter_tersalurkan'], $baris['liter_total']])
            ->values();
    }

    /** Angka yang sama untuk rekap petugas dan rekap wilayah. */
    private function hitung(Collection $grup): array
    {
        $selesai = $grup->where('status_bantuan', 'Selesai');

        return [
            'pengiriman'        => $grup->count(),
            'selesai'           => $selesai->count(),
            'dalam_pengiriman'  => $grup->count() - $selesai->count(),
            'kk_terlayani'      => (int) $grup->pluck('laporan')->filter()->unique('id')->sum('jumlah_kk_terdampak'),
            'liter_tersalurkan' => (int) $selesai->sum('alokasi_tangki_liter'),
            'liter_total'       => (int) $grup->sum('alokasi_tangki_liter'),
            'terakhir'          => $grup->max('diverifikasi_at'),
        ];
    }

    // PBI-27: data lama sebelum pencatatan verifikasi memakai nama petugas penetapan.
    private function namaPetugas(PenetapanBantuan $penetapan): string
    {
        return $penetapan->petugas_verifikasi ?: ($penetapan->petugas_bpbd ?: 'Tidak diketahui');
    }

    private function tanggal(mixed $nilai): ?Carbon
    {
        if (! is_string($nilai) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai)) {
            return null;
        }

        try {
            $tanggal = Carbon::createFromFormat('!Y-m-d', $nilai);
        } catch (\Throwable) {
            return null;
        }

        // Tolak tanggal yang "meluber", misalnya 2026-02-31.
        return $tanggal->format('Y-m-d') === $nilai ? $tanggal : null;
    }
}