<?php

namespace Tests\Feature;

use App\Models\InspeksiLapangan;
use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-42: Ketua RT melihat detail hasil pengecekan lapangan petugas BPBD.
 */
class HasilPengecekanLapanganRtTest extends TestCase
{
    use RefreshDatabase;

    private function buatLaporan(User $rt, string $kode, int $status = 1): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Contoh No. 1',
            'jumlah_kk_terdampak' => 25,
            'status'              => $status,
        ]);
    }

    private function buatInspeksi(LaporanPaceklik $laporan, array $ubah = []): InspeksiLapangan
    {
        $penetapan = PenetapanBantuan::create([
            'laporan_id'           => $laporan->id,
            'nomor_surat_tugas'    => 'ST/PBI42/' . $laporan->kode,
            'petugas_bpbd'         => 'Admin BPBD',
            'alokasi_tangki_liter' => 10000,
            'jadwal_distribusi'    => now()->addDays(2)->toDateString(),
            'status_bantuan'       => 'Dalam Pengiriman',
        ]);

        return InspeksiLapangan::create(array_merge([
            'laporan_id'       => $laporan->id,
            'penetapan_id'     => $penetapan->id,
            'kondisi_akses'    => 'Dapat dilalui',
            'alamat_sesuai'    => true,
            'jumlah_kk_sesuai' => true,
            'catatan'          => 'Akses jalan sempit namun tangki dapat masuk.',
            'petugas'          => 'Petugas Asep',
            'diperiksa_at'     => now(),
        ], $ubah));
    }

    public function test_rt_melihat_detail_hasil_pengecekan_lapangan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->buatLaporan($rt, 'LP-TES-4201');
        $this->buatInspeksi($laporan);
        $laporan->ubahStatus(2);

        $this->actingAs($rt)
            ->get(route('rt.laporan.show', 'LP-TES-4201'))
            ->assertOk()
            ->assertSee('Hasil Pengecekan Lapangan')
            ->assertSee('Dapat dilalui')
            ->assertSee('Sesuai laporan')
            ->assertSee('Akses jalan sempit namun tangki dapat masuk.')
            ->assertSee('Petugas Asep')
            ->assertDontSee('berbeda dari laporan Anda');
    }

    public function test_ketidaksesuaian_data_diberi_peringatan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->buatLaporan($rt, 'LP-TES-4202');
        $this->buatInspeksi($laporan, [
            'kondisi_akses'    => 'Sulit dilalui',
            'jumlah_kk_sesuai' => false,
        ]);
        $laporan->ubahStatus(2);

        $this->actingAs($rt)
            ->get(route('rt.laporan.show', 'LP-TES-4202'))
            ->assertOk()
            ->assertSee('Sulit dilalui')
            ->assertSee('Tidak sesuai')
            ->assertSee('berbeda dari laporan Anda');
    }

    public function test_laporan_selesai_menampilkan_alasan_dan_hasil_pengecekan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->buatLaporan($rt, 'LP-TES-4203');
        $this->buatInspeksi($laporan);
        $laporan->ubahStatus(2);
        $laporan->keteranganStatus = 'Penyaluran bantuan selesai (ST/PBI42/LP-TES-4203)';
        $laporan->ubahStatus(3);

        $this->actingAs($rt)
            ->get(route('rt.laporan.show', 'LP-TES-4203'))
            ->assertOk()
            ->assertSee('Laporan ditandai Selesai')
            ->assertSee('Penyaluran bantuan selesai (ST/PBI42/LP-TES-4203)', false)
            ->assertSee('Akses jalan sempit namun tangki dapat masuk.');
    }

    public function test_laporan_menunggu_menampilkan_pesan_belum_dicek(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $this->buatLaporan($rt, 'LP-TES-4204');

        $this->actingAs($rt)
            ->get(route('rt.laporan.show', 'LP-TES-4204'))
            ->assertOk()
            ->assertSee('Pengecekan lapangan belum dilakukan')
            ->assertDontSee('Laporan ditandai Selesai');
    }

    public function test_laporan_diverifikasi_tanpa_data_pengecekan_tidak_error(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->buatLaporan($rt, 'LP-TES-4205');
        $laporan->ubahStatus(2);

        $this->actingAs($rt)
            ->get(route('rt.laporan.show', 'LP-TES-4205'))
            ->assertOk()
            ->assertSee('Tidak ada data pengecekan lapangan yang tercatat');
    }

    public function test_hasil_pengecekan_laporan_rt_lain_tidak_terlihat(): void
    {
        $rtA = User::factory()->create(['role' => 'rt']);
        $rtB = User::factory()->create(['role' => 'rt']);
        $this->buatLaporan($rtA, 'LP-TES-4206');
        $laporanB = $this->buatLaporan($rtB, 'LP-TES-4207');
        $this->buatInspeksi($laporanB, ['catatan' => 'Catatan pengecekan rahasia B']);
        $laporanB->ubahStatus(2);

        $this->actingAs($rtA)
            ->get(route('rt.laporan.show', 'LP-TES-4206'))
            ->assertOk()
            ->assertDontSee('Catatan pengecekan rahasia B');

        $this->actingAs($rtA)
            ->get(route('rt.laporan.show', 'LP-TES-4207'))
            ->assertNotFound();
    }

    public function test_catatan_pengecekan_aman_dari_html(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->buatLaporan($rt, 'LP-TES-4208');
        $this->buatInspeksi($laporan, ['catatan' => '<script>alert(1)</script>']);
        $laporan->ubahStatus(2);

        $this->actingAs($rt)
            ->get(route('rt.laporan.show', 'LP-TES-4208'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}