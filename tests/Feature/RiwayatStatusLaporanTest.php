<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\LogStatusLaporan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-35: Ketua RT melihat riwayat perubahan status laporannya.
 */
class RiwayatStatusLaporanTest extends TestCase
{
    use RefreshDatabase;

    private function buatLaporan(User $rt, string $kode): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Contoh No. 1',
            'jumlah_kk_terdampak' => 10,
            'status'              => 1,
        ]);
    }

    public function test_riwayat_menampilkan_perubahan_status_dan_nama_petugas(): void
    {
        $rt   = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas Asep']);
        $laporan = $this->buatLaporan($rt, 'LP-TES-0101');

        $this->actingAs($bpbd);
        $laporan->ubahStatus(2);

        $this->actingAs($rt)
            ->get(route('rt.laporan.show', 'LP-TES-0101'))
            ->assertOk()
            ->assertSee('Riwayat Perubahan Status')
            ->assertSee('Laporan dikirim')
            ->assertSee('Status diubah menjadi Diverifikasi')
            ->assertSee('Petugas Asep')
            ->assertSee('Terbaru');
    }

    public function test_riwayat_diurutkan_dari_yang_terbaru(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->buatLaporan($rt, 'LP-TES-0102');

        $laporan->keteranganStatus = 'Tim verifikasi sudah ke lokasi';
        $laporan->ubahStatus(2);
        $laporan->keteranganStatus = 'Bantuan air sudah tersalurkan';
        $laporan->ubahStatus(3);

        $this->actingAs($rt)
            ->get(route('rt.laporan.show', 'LP-TES-0102'))
            ->assertOk()
            ->assertSeeInOrder([
                'Bantuan air sudah tersalurkan',
                'Tim verifikasi sudah ke lokasi',
                'Laporan dikirim',
            ]);
    }

    public function test_tampil_pesan_kosong_jika_belum_ada_riwayat(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->buatLaporan($rt, 'LP-TES-0103');
        LogStatusLaporan::where('laporan_id', $laporan->id)->delete();

        $this->actingAs($rt)
            ->get(route('rt.laporan.show', 'LP-TES-0103'))
            ->assertOk()
            ->assertSee('Belum ada riwayat perubahan status');
    }

    public function test_riwayat_laporan_rt_lain_tidak_terlihat(): void
    {
        $rtA = User::factory()->create(['role' => 'rt']);
        $rtB = User::factory()->create(['role' => 'rt']);
        $laporanA = $this->buatLaporan($rtA, 'LP-TES-0104');
        $laporanB = $this->buatLaporan($rtB, 'LP-TES-0105');

        $laporanB->keteranganStatus = 'Catatan rahasia laporan B';
        $laporanB->ubahStatus(2);

        // Halaman laporan sendiri tidak memuat riwayat laporan lain.
        $this->actingAs($rtA)
            ->get(route('rt.laporan.show', $laporanA->kode))
            ->assertOk()
            ->assertDontSee('Catatan rahasia laporan B');

        // Membuka laporan RT lain ditolak.
        $this->actingAs($rtA)
            ->get(route('rt.laporan.show', $laporanB->kode))
            ->assertNotFound();
    }

    public function test_bpbd_tidak_bisa_membuka_halaman_riwayat_rt(): void
    {
        $rt   = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $this->buatLaporan($rt, 'LP-TES-0106');

        $this->actingAs($bpbd)
            ->get(route('rt.laporan.show', 'LP-TES-0106'))
            ->assertForbidden();
    }
}