<?php

namespace App\Support;

/**
 * PBI-29: pembuat file PDF sederhana tanpa package tambahan.
 *
 * Cukup untuk dokumen administrasi: teks (Helvetica & Helvetica-Bold), garis, kotak,
 * dan banyak halaman ukuran A4. Tidak memakai composer package agar composer.json /
 * composer.lock tim tidak berubah (sama seperti heatmap PBI-18 yang tanpa plugin).
 *
 * Koordinat memakai satuan point (1/72 inci) dan diukur dari KIRI-ATAS halaman,
 * supaya mudah dibaca seperti menyusun HTML. Konversi ke koordinat PDF (kiri-bawah)
 * dilakukan di dalam kelas ini.
 */
class PdfSederhana
{
    public const LEBAR  = 595.28; // A4
    public const TINGGI = 841.89;

    /** @var string[] isi (content stream) setiap halaman */
    private array $halaman = [];

    private int $aktif = -1;

    // Lebar karakter font standar (per 1000 unit), kode 32..126.
    private const LEBAR_HELVETICA = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    private const LEBAR_HELVETICA_BOLD = [
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584,
    ];

    // Karakter Windows-1252 di luar ASCII yang sering muncul.
    private const LEBAR_KHUSUS = [
        0x85 => 1000, // …
        0x95 => 350,  // •
        0x96 => 556,  // –
        0x97 => 1000, // —
        0xB7 => 278,  // ·
    ];

    public function halamanBaru(): void
    {
        $this->halaman[] = '';
        $this->aktif = count($this->halaman) - 1;
    }

    public function jumlahHalaman(): int
    {
        return count($this->halaman);
    }

    /** Pindah ke halaman tertentu (0-based), misalnya untuk menulis footer "Halaman x dari y". */
    public function pilihHalaman(int $indeks): void
    {
        $this->aktif = $indeks;
    }

    /**
     * Tulis satu baris teks. $y adalah posisi garis dasar (baseline) dari atas halaman.
     *
     * @param  array{0: float, 1: float, 2: float}  $warna  RGB 0..1
     */
    public function teks(float $x, float $y, string $teks, float $ukuran = 10, bool $tebal = false, array $warna = [0, 0, 0]): void
    {
        $font = $tebal ? 'F2' : 'F1';

        $this->tulis(sprintf(
            "BT %s rg /%s %s Tf %s %s Td (%s) Tj ET\n",
            $this->warna($warna),
            $font,
            $this->angka($ukuran),
            $this->angka($x),
            $this->angka(self::TINGGI - $y),
            $this->escape($this->keWinAnsi($teks))
        ));
    }

    public function teksKanan(float $xKanan, float $y, string $teks, float $ukuran = 10, bool $tebal = false, array $warna = [0, 0, 0]): void
    {
        $this->teks($xKanan - $this->lebarTeks($teks, $ukuran, $tebal), $y, $teks, $ukuran, $tebal, $warna);
    }

    public function teksTengah(float $xTengah, float $y, string $teks, float $ukuran = 10, bool $tebal = false, array $warna = [0, 0, 0]): void
    {
        $this->teks($xTengah - $this->lebarTeks($teks, $ukuran, $tebal) / 2, $y, $teks, $ukuran, $tebal, $warna);
    }

    public function garis(float $x1, float $y1, float $x2, float $y2, float $tebal = 0.5, array $warna = [0, 0, 0]): void
    {
        $this->tulis(sprintf(
            "q %s RG %s w %s %s m %s %s l S Q\n",
            $this->warna($warna),
            $this->angka($tebal),
            $this->angka($x1),
            $this->angka(self::TINGGI - $y1),
            $this->angka($x2),
            $this->angka(self::TINGGI - $y2)
        ));
    }

    /** Kotak berisi warna. $y adalah sisi ATAS kotak, diukur dari atas halaman. */
    public function kotak(float $x, float $y, float $lebar, float $tinggi, array $warnaIsi, ?array $warnaGaris = null): void
    {
        $operator = $warnaGaris ? 'B' : 'f';
        $garis = $warnaGaris ? $this->warna($warnaGaris) . ' RG 0.5 w ' : '';

        $this->tulis(sprintf(
            "q %s rg %s%s %s %s %s re %s Q\n",
            $this->warna($warnaIsi),
            $garis,
            $this->angka($x),
            $this->angka(self::TINGGI - $y - $tinggi),
            $this->angka($lebar),
            $this->angka($tinggi),
            $operator
        ));
    }

    public function lebarTeks(string $teks, float $ukuran = 10, bool $tebal = false): float
    {
        $tabel = $tebal ? self::LEBAR_HELVETICA_BOLD : self::LEBAR_HELVETICA;
        $total = 0;

        foreach (str_split($this->keWinAnsi($teks)) as $huruf) {
            $kode = ord($huruf);
            $total += match (true) {
                $kode >= 32 && $kode <= 126 => $tabel[$kode - 32],
                isset(self::LEBAR_KHUSUS[$kode]) => self::LEBAR_KHUSUS[$kode],
                default => 556,
            };
        }

        return $total * $ukuran / 1000;
    }

    /**
     * Pecah teks menjadi beberapa baris agar muat pada lebar tertentu.
     * Baris baru (\n) dari teks asli tetap dipertahankan.
     *
     * @return string[]
     */
    public function bungkus(string $teks, float $lebarMaks, float $ukuran = 10, bool $tebal = false): array
    {
        $hasil = [];

        foreach (preg_split('/\R/u', $teks) as $paragraf) {
            $baris = '';

            foreach (preg_split('/\s+/u', trim($paragraf)) as $kata) {
                if ($kata === '') {
                    continue;
                }

                $calon = $baris === '' ? $kata : $baris . ' ' . $kata;

                if ($this->lebarTeks($calon, $ukuran, $tebal) <= $lebarMaks) {
                    $baris = $calon;
                    continue;
                }

                if ($baris !== '') {
                    $hasil[] = $baris;
                }

                // Kata yang lebih panjang dari satu baris dipotong per karakter.
                while ($this->lebarTeks($kata, $ukuran, $tebal) > $lebarMaks && mb_strlen($kata) > 1) {
                    $potong = mb_strlen($kata);
                    while ($potong > 1 && $this->lebarTeks(mb_substr($kata, 0, $potong), $ukuran, $tebal) > $lebarMaks) {
                        $potong--;
                    }
                    $hasil[] = mb_substr($kata, 0, $potong);
                    $kata = mb_substr($kata, $potong);
                }

                $baris = $kata;
            }

            $hasil[] = $baris;
        }

        return $hasil;
    }

    /** Hasil akhir: isi file PDF (bytes). */
    public function keluaran(string $judul = 'Dokumen'): string
    {
        if ($this->halaman === []) {
            $this->halamanBaru();
        }

        $objek = [];
        $jumlah = count($this->halaman);

        // 1: katalog, 2: daftar halaman, 3-4: font, 5: info dokumen, lalu (halaman, isi) berpasangan.
        $kids = [];
        for ($i = 0; $i < $jumlah; $i++) {
            $kids[] = (6 + $i * 2) . ' 0 R';
        }

        $objek[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objek[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $jumlah . ' >>';
        $objek[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objek[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objek[5] = '<< /Title (' . $this->escape($this->keWinAnsi($judul)) . ') /Producer (TirtaWarga)'
            . ' /CreationDate (D:' . now()->format('YmdHis') . ') >>';

        foreach ($this->halaman as $i => $isi) {
            $nomorHalaman = 6 + $i * 2;
            $nomorIsi = $nomorHalaman + 1;

            $objek[$nomorHalaman] = '<< /Type /Page /Parent 2 0 R'
                . ' /MediaBox [0 0 ' . $this->angka(self::LEBAR) . ' ' . $this->angka(self::TINGGI) . ']'
                . ' /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >>'
                . ' /Contents ' . $nomorIsi . ' 0 R >>';
            $objek[$nomorIsi] = '<< /Length ' . strlen($isi) . " >>\nstream\n" . $isi . "endstream";
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $posisi = [];

        ksort($objek);
        foreach ($objek as $nomor => $isiObjek) {
            $posisi[$nomor] = strlen($pdf);
            $pdf .= $nomor . " 0 obj\n" . $isiObjek . "\nendobj\n";
        }

        $awalXref = strlen($pdf);
        $total = count($objek) + 1;

        $pdf .= "xref\n0 " . $total . "\n0000000000 65535 f \n";
        for ($n = 1; $n < $total; $n++) {
            $pdf .= sprintf("%010d 00000 n \n", $posisi[$n]);
        }

        $pdf .= "trailer\n<< /Size " . $total . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . $awalXref . "\n%%EOF\n";

        return $pdf;
    }

    private function tulis(string $perintah): void
    {
        if ($this->aktif < 0) {
            $this->halamanBaru();
        }

        $this->halaman[$this->aktif] .= $perintah;
    }

    /** Ubah UTF-8 ke Windows-1252 (encoding font standar PDF). Karakter lain diganti yang mirip. */
    private function keWinAnsi(string $teks): string
    {
        $teks = strtr($teks, ['→' => '->', '←' => '<-', '✓' => 'v', '“' => '"', '”' => '"', '‘' => "'", '’' => "'"]);
        $hasil = @mb_convert_encoding($teks, 'Windows-1252', 'UTF-8');

        return $hasil === false ? preg_replace('/[^\x20-\x7E]/', '?', $teks) : $hasil;
    }

    private function escape(string $teks): string
    {
        return strtr($teks, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }

    private function warna(array $rgb): string
    {
        return implode(' ', array_map(fn ($v) => $this->angka((float) $v), $rgb));
    }

    private function angka(float $nilai): string
    {
        return rtrim(rtrim(number_format($nilai, 2, '.', ''), '0'), '.') ?: '0';
    }
}