<?php

namespace App\Support;

use App\Models\InspeksiLapangan;
use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use Illuminate\Support\Carbon;

/**
 * PBI-29: menyusun dokumen PDF "Hasil Verifikasi Pengiriman Bantuan Air Bersih"
 * dari data pengiriman terverifikasi (PBI-28) untuk arsip administrasi BPBD.
 */
class PdfHasilVerifikasi
{
    private const KIRI   = 50;
    private const KANAN  = PdfSederhana::LEBAR - 50;
    private const ATAS   = 56;
    private const BAWAH  = PdfSederhana::TINGGI - 70; // batas isi; di bawahnya footer
    private const LEBAR_LABEL = 150;

    private const HITAM   = [0.06, 0.11, 0.24];
    private const ABU     = [0.45, 0.48, 0.56];
    private const GARIS   = [0.85, 0.87, 0.91];
    private const LATAR   = [0.94, 0.96, 0.99];
    private const BIRU    = [0.18, 0.44, 0.84];

    private PdfSederhana $pdf;

    private float $y = self::ATAS;

    public function __construct(
        private PenetapanBantuan $penetapan,
        private ?InspeksiLapangan $inspeksi,
        private string $dicetakOleh,
    ) {
        $this->pdf = new PdfSederhana();
    }

    /** Nama file unduhan, contoh: Hasil-Verifikasi-ST-BPBD-20261215-A1B9.pdf */
    public static function namaFile(PenetapanBantuan $penetapan): string
    {
        $nomor = trim(preg_replace('/[^A-Za-z0-9]+/', '-', (string) $penetapan->nomor_surat_tugas), '-');

        return 'Hasil-Verifikasi-' . ($nomor !== '' ? $nomor : $penetapan->id) . '.pdf';
    }

    public function buat(): string
    {
        $penetapan = $this->penetapan;
        $laporan = $penetapan->laporan;
        $dicetakPada = now();
        $angka = fn ($nilai) => number_format((int) $nilai, 0, ',', '.');
        $waktu = fn ($nilai) => $nilai ? Carbon::parse($nilai)->format('d/m/Y H.i') : '-';
        $petugasVerifikasi = $penetapan->petugas_verifikasi ?? $penetapan->petugas_bpbd;

        $this->pdf->halamanBaru();
        $this->kop($penetapan);

        $this->bagian('A. Data Pengiriman');
        $this->baris('No. Surat Tugas', $penetapan->nomor_surat_tugas);
        $this->baris('Tanggal Penetapan', $waktu($penetapan->created_at));
        $this->baris('Petugas Penetapan', $penetapan->petugas_bpbd);
        $this->baris('Alokasi Air', $angka($penetapan->alokasi_tangki_liter) . ' liter (' . $angka($penetapan->alokasi_tangki_liter / 5000) . ' tangki @ 5.000 liter)');
        $this->baris('Jadwal Distribusi', Carbon::parse($penetapan->jadwal_distribusi)->format('d/m/Y'));
        $this->baris('Status Bantuan', $penetapan->status_bantuan);

        $this->bagian('B. Hasil Verifikasi');
        $this->baris('Waktu Verifikasi', $penetapan->diverifikasi_at ? $waktu($penetapan->diverifikasi_at) : 'Tidak tercatat');
        $this->baris('Petugas Verifikasi', $petugasVerifikasi);
        $this->baris('Catatan Verifikasi', $penetapan->catatan_verifikasi ?: 'Tidak ada catatan.');

        $this->bagian('C. Wilayah Penerima');
        $this->baris('ID Laporan', $laporan->kode ?? '-');
        $this->baris('Alamat', $laporan->alamat ?? '-');
        $this->baris('Pelapor (Ketua RT)', $laporan?->user?->name ?? 'Tidak diketahui');
        $this->baris('Warga Terdampak', $angka($laporan->jumlah_kk_terdampak ?? 0) . ' KK');
        $this->baris('Tingkat Keparahan', $laporan->tingkat_keparahan ?? '-');
        $this->baris('Status Laporan', LaporanPaceklik::STATUS_LABELS[$laporan->status ?? 0] ?? '-');
        $this->baris('Tanggal Lapor', $waktu($laporan?->tanggal_lapor));

        $this->bagian('D. Hasil Pengecekan Lapangan');
        if ($this->inspeksi) {
            $this->baris('Kondisi Akses Jalan', $this->inspeksi->kondisi_akses);
            $this->baris('Alamat Sesuai Laporan', $this->inspeksi->alamat_sesuai ? 'Ya' : 'Tidak');
            $this->baris('Jumlah KK Sesuai', $this->inspeksi->jumlah_kk_sesuai ? 'Ya' : 'Tidak');
            $this->baris('Diperiksa', $waktu($this->inspeksi->diperiksa_at) . ' oleh ' . $this->inspeksi->petugas);
            $this->baris('Catatan Pengecekan', $this->inspeksi->catatan);
        } else {
            $this->baris('Keterangan', 'Pengecekan lapangan untuk pengiriman ini belum dicatat.');
        }

        $this->bagian('E. Riwayat Status Laporan');
        $this->riwayat($laporan, $waktu);

        $this->tandaTangan($petugasVerifikasi, $dicetakPada);
        $this->footer($dicetakPada);

        return $this->pdf->keluaran('Hasil Verifikasi ' . $penetapan->nomor_surat_tugas);
    }

    private function kop(PenetapanBantuan $penetapan): void
    {
        $tengah = PdfSederhana::LEBAR / 2;

        $this->pdf->teksTengah($tengah, $this->y, 'BADAN PENANGGULANGAN BENCANA DAERAH', 13, true, self::HITAM);
        $this->pdf->teksTengah($tengah, $this->y + 15, 'TirtaWarga - Sistem Pelaporan Paceklik Air Bersih', 9, false, self::ABU);
        $this->pdf->garis(self::KIRI, $this->y + 24, self::KANAN, $this->y + 24, 1.5, self::HITAM);
        $this->pdf->garis(self::KIRI, $this->y + 27, self::KANAN, $this->y + 27, 0.5, self::HITAM);

        $this->y += 52;
        $this->pdf->teksTengah($tengah, $this->y, 'HASIL VERIFIKASI PENGIRIMAN BANTUAN AIR BERSIH', 12, true, self::HITAM);
        $this->pdf->teksTengah($tengah, $this->y + 15, 'Nomor: ' . $penetapan->nomor_surat_tugas, 10, false, self::HITAM);
        $this->y += 34;
    }

    private function bagian(string $judul): void
    {
        $this->pastikanRuang(44);

        $this->y += 6;
        $this->pdf->kotak(self::KIRI, $this->y, self::KANAN - self::KIRI, 20, self::LATAR);
        $this->pdf->garis(self::KIRI, $this->y, self::KIRI, $this->y + 20, 2.5, self::BIRU);
        $this->pdf->teks(self::KIRI + 10, $this->y + 14, $judul, 10.5, true, self::HITAM);
        $this->y += 28;
    }

    private function baris(string $label, ?string $nilai): void
    {
        $xNilai = self::KIRI + self::LEBAR_LABEL;
        $lebarNilai = self::KANAN - $xNilai - 6;
        $daftarBaris = $this->pdf->bungkus((string) ($nilai ?? '-'), $lebarNilai, 10);
        $tinggiBaris = 13;

        $this->pastikanRuang(count($daftarBaris) * $tinggiBaris + 6);

        $this->pdf->teks(self::KIRI + 10, $this->y + 9, $label, 9.5, false, self::ABU);
        $this->pdf->teks($xNilai - 12, $this->y + 9, ':', 9.5, false, self::ABU);

        foreach ($daftarBaris as $i => $teks) {
            $this->pdf->teks($xNilai, $this->y + 9 + $i * $tinggiBaris, $teks, 10, false, self::HITAM);
        }

        $this->y += count($daftarBaris) * $tinggiBaris + 6;
    }

    private function riwayat(?LaporanPaceklik $laporan, callable $waktu): void
    {
        $log = $laporan?->logStatus ?? collect();

        if ($log->isEmpty()) {
            $this->baris('Keterangan', 'Belum ada riwayat status.');

            return;
        }

        // Kolom: Waktu | Status | Keterangan | Petugas
        $kolom = [
            ['x' => self::KIRI,       'lebar' => 82,  'judul' => 'Waktu'],
            ['x' => self::KIRI + 82,  'lebar' => 74,  'judul' => 'Status'],
            ['x' => self::KIRI + 156, 'lebar' => 229, 'judul' => 'Keterangan'],
            ['x' => self::KIRI + 385, 'lebar' => self::KANAN - self::KIRI - 385, 'judul' => 'Petugas'],
        ];

        $kepala = function () use ($kolom) {
            foreach ($kolom as $k) {
                $this->pdf->teks($k['x'] + 6, $this->y + 10, $k['judul'], 9, true, self::ABU);
            }
            $this->pdf->garis(self::KIRI, $this->y + 16, self::KANAN, $this->y + 16, 0.75, self::GARIS);
            $this->y += 22;
        };

        $this->pastikanRuang(40);
        $kepala();

        foreach ($log as $entri) {
            $keterangan = $entri->keterangan ?: 'Perubahan status';
            if ($entri->catatan) {
                $keterangan .= "\nCatatan: " . $entri->catatan;
            }

            $isi = [
                $this->pdf->bungkus($waktu($entri->created_at), $kolom[0]['lebar'] - 10, 9),
                $this->pdf->bungkus(LaporanPaceklik::STATUS_LABELS[$entri->status_baru] ?? '-', $kolom[1]['lebar'] - 10, 9),
                $this->pdf->bungkus($keterangan, $kolom[2]['lebar'] - 10, 9),
                $this->pdf->bungkus($entri->petugas ?: '-', $kolom[3]['lebar'] - 10, 9),
            ];
            $jumlahBaris = max(array_map('count', $isi));
            $tinggi = $jumlahBaris * 12 + 8;

            if ($this->y + $tinggi > self::BAWAH) {
                $this->pdf->halamanBaru();
                $this->y = self::ATAS;
                $kepala();
            }

            foreach ($isi as $i => $barisKolom) {
                foreach ($barisKolom as $j => $teks) {
                    $this->pdf->teks($kolom[$i]['x'] + 6, $this->y + 9 + $j * 12, $teks, 9, $i === 1, self::HITAM);
                }
            }

            $this->y += $tinggi;
            $this->pdf->garis(self::KIRI, $this->y - 3, self::KANAN, $this->y - 3, 0.5, self::GARIS);
        }
    }

    private function tandaTangan(string $petugas, Carbon $dicetakPada): void
    {
        $this->pastikanRuang(110);

        $x = self::KANAN - 190;
        $this->y += 24;
        $this->pdf->teks($x, $this->y, 'Bandung, ' . $dicetakPada->format('d/m/Y'), 10, false, self::HITAM);
        $this->pdf->teks($x, $this->y + 14, 'Petugas Verifikasi,', 10, false, self::HITAM);
        $this->pdf->teks($x, $this->y + 74, $petugas, 10, true, self::HITAM);
        $this->pdf->garis($x, $this->y + 78, $x + max(120, $this->pdf->lebarTeks($petugas, 10, true)), $this->y + 78, 0.75, self::HITAM);
        $this->y += 90;
    }

    private function footer(Carbon $dicetakPada): void
    {
        $total = $this->pdf->jumlahHalaman();
        $yFooter = PdfSederhana::TINGGI - 40;
        $keterangan = 'Dokumen dibuat otomatis oleh TirtaWarga pada ' . $dicetakPada->format('d/m/Y H.i')
            . ' oleh ' . $this->dicetakOleh . '.';

        for ($i = 0; $i < $total; $i++) {
            $this->pdf->pilihHalaman($i);
            $this->pdf->garis(self::KIRI, $yFooter - 12, self::KANAN, $yFooter - 12, 0.5, self::GARIS);
            $this->pdf->teks(self::KIRI, $yFooter, $keterangan, 8, false, self::ABU);
            $this->pdf->teksKanan(self::KANAN, $yFooter, 'Halaman ' . ($i + 1) . ' dari ' . $total, 8, false, self::ABU);
        }
    }

    private function pastikanRuang(float $tinggi): void
    {
        if ($this->y + $tinggi > self::BAWAH) {
            $this->pdf->halamanBaru();
            $this->y = self::ATAS;
        }
    }
}