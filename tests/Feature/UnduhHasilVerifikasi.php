<?php

namespace Tests\Feature;

use App\Models\InspeksiLapangan;
use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use App\Models\User;
use App\Support\PdfSederhana;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

// PBI-29: petugas BPBD mengunduh hasil verifikasi pengiriman dalam PDF
class UnduhHasilVerifikasiTest extends TestCase
{
    use RefreshDatabase;

    private function makeReport(User $rt, string $kode, int $kk = 30): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Arsip ' . $kode,
            'jumlah_kk_terdampak' => $kk,
            'keterangan'          => 'Sumur warga kering.',
            'status'              => 1,
            'tingkat_keparahan'   => 'Kritis',
        ]);
    }

    private function tetapkan(LaporanPaceklik $laporan, string $nomor, int $liter = 10000): PenetapanBantuan
    {
        return PenetapanBantuan::create([
            'laporan_id'           => $laporan->id,
            'nomor_surat_tugas'    => $nomor,
            'petugas_bpbd'         => 'Petugas Penetapan',
            'alokasi_tangki_liter' => $liter,
            'jadwal_distribusi'    => now()->addDay()->toDateString(),
            'status_bantuan'       => 'Aktif',
        ]);
    }

    private function verifikasi(PenetapanBantuan $penetapan, string $petugas = 'Petugas Verifikator', ?Carbon $waktu = null): PenetapanBantuan
    {
        $penetapan->forceFill([
            'status_bantuan'     => 'Dalam Pengiriman',
            'diverifikasi_at'    => $waktu ?? now(),
            'petugas_verifikasi' => $petugas,
        ])->save();

        return $penetapan->refresh();
    }

    public function test_bpbd_mengunduh_pdf_hasil_verifikasi(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Admin Arsip']);
        $rt = User::factory()->create(['role' => 'rt', 'name' => 'Ketua RT Cicaheum']);
        $penetapan = $this->verifikasi(
            $this->tetapkan($this->makeReport($rt, 'LP-PBI29-0001', 42), 'ST/BPBD/PBI29/0001', 15000),
            'Rina Verifikator',
            Carbon::parse('2026-12-10 09:30:00')
        );

        $respon = $this->actingAs($bpbd)->get(route('bpbd.pengiriman.pdf', $penetapan));

        $respon->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('Hasil-Verifikasi-ST-BPBD-PBI29-0001.pdf');

        $isi = $respon->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $isi);
        $this->assertStringEndsWith("%%EOF\n", $isi);

        // Teks disimpan tanpa kompresi, jadi bisa dicek langsung.
        foreach ([
            'HASIL VERIFIKASI PENGIRIMAN BANTUAN AIR BERSIH',
            'ST/BPBD/PBI29/0001',
            'LP-PBI29-0001',
            'Jl. Arsip LP-PBI29-0001',
            'Ketua RT Cicaheum',
            'Rina Verifikator',
            '10/12/2026 09.30',
            '15.000 liter',
            '42 KK',
            'Admin Arsip',
            'Halaman 1 dari',
        ] as $teks) {
            $this->assertStringContainsString($teks, $isi, "PDF tidak memuat: {$teks}");
        }
    }

    public function test_pdf_memuat_hasil_pengecekan_lapangan(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI29-0002');
        $penetapan = $this->verifikasi($this->tetapkan($laporan, 'ST/BPBD/PBI29/0002'));

        InspeksiLapangan::create([
            'laporan_id'       => $laporan->id,
            'penetapan_id'     => $penetapan->id,
            'kondisi_akses'    => 'Sulit dilalui',
            'alamat_sesuai'    => true,
            'jumlah_kk_sesuai' => false,
            'catatan'          => 'Jalan menanjak, tangki kecil dipakai.',
            'petugas'          => 'Petugas Lapangan',
            'diperiksa_at'     => now(),
        ]);

        $isi = $this->actingAs($bpbd)->get(route('bpbd.pengiriman.pdf', $penetapan))->assertOk()->getContent();

        $this->assertStringContainsString('Sulit dilalui', $isi);
        $this->assertStringContainsString('Jalan menanjak, tangki kecil dipakai.', $isi);
        $this->assertStringContainsString('Petugas Lapangan', $isi);
    }

    public function test_pdf_pengiriman_selesai_bisa_diunduh(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI29-0003'), 'ST/BPBD/PBI29/0003'));
        $penetapan->forceFill(['status_bantuan' => 'Selesai'])->save();

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.pdf', $penetapan))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_riwayat_panjang_dibagi_ke_beberapa_halaman(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI29-0004');
        $penetapan = $this->verifikasi($this->tetapkan($laporan, 'ST/BPBD/PBI29/0004'));

        for ($i = 1; $i <= 40; $i++) {
            $laporan->tulisLogStatus(1, 1, 'Catatan tindak lanjut nomor ' . $i . ' untuk memastikan tabel riwayat bisa pindah halaman.');
        }

        $isi = $this->actingAs($bpbd)->get(route('bpbd.pengiriman.pdf', $penetapan))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/\/Count [2-9]/', $isi);
        $this->assertStringContainsString('Catatan tindak lanjut nomor 40', $isi);
        $this->assertStringContainsString('Halaman 2 dari', $isi);
    }

    public function test_tombol_unduh_pdf_tampil_di_detail_pengiriman(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI29-0005'), 'ST/BPBD/PBI29/0005'));

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.show', $penetapan))
            ->assertOk()
            ->assertSee(route('bpbd.pengiriman.pdf', $penetapan), false)
            ->assertSee('Unduh PDF');
    }

    public function test_penetapan_belum_diverifikasi_atau_dibatalkan_tidak_bisa_diunduh(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $aktif = $this->tetapkan($this->makeReport($rt, 'LP-PBI29-0006'), 'ST/BPBD/PBI29/0006');
        $batal = $this->tetapkan($this->makeReport($rt, 'LP-PBI29-0007'), 'ST/BPBD/PBI29/0007');
        $batal->forceFill(['status_bantuan' => 'Dibatalkan'])->save();

        $this->actingAs($bpbd)->get(route('bpbd.pengiriman.pdf', $aktif))->assertNotFound();
        $this->actingAs($bpbd)->get(route('bpbd.pengiriman.pdf', $batal))->assertNotFound();
        $this->actingAs($bpbd)->get('/bpbd/pengiriman-terverifikasi/99999/pdf')->assertNotFound();
    }

    public function test_ketua_rt_dan_tamu_tidak_bisa_mengunduh(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI29-0008'), 'ST/BPBD/PBI29/0008'));

        $this->actingAs($rt)->get(route('bpbd.pengiriman.pdf', $penetapan))->assertForbidden();

        auth()->logout();
        $this->get(route('bpbd.pengiriman.pdf', $penetapan))->assertRedirect(route('login'));
    }

    public function test_pembuat_pdf_membungkus_teks_panjang_dan_karakter_khusus(): void
    {
        $pdf = new PdfSederhana();

        $baris = $pdf->bungkus(str_repeat('kata ', 60), 200, 10);
        $this->assertGreaterThan(1, count($baris));
        foreach ($baris as $b) {
            $this->assertLessThanOrEqual(200, $pdf->lebarTeks($b, 10));
        }

        $pdf->teks(50, 50, 'Kurung (tes) \\ garis — dan → panah');
        $isi = $pdf->keluaran();
        $this->assertStringContainsString('Kurung \\(tes\\) \\\\ garis', $isi);
        $this->assertStringContainsString('-> panah', $isi);
    }
}