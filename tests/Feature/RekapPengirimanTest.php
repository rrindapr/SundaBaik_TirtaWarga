<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

// PBI-30: rekap pengiriman per petugas dan wilayah
class RekapPengirimanTest extends TestCase
{
    use RefreshDatabase;

    private function makeReport(User $rt, string $kode, int $kk = 20): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Alamat ' . $kode,
            'jumlah_kk_terdampak' => $kk,
            'status'              => 1,
            'tingkat_keparahan'   => 'Sedang',
        ]);
    }

    // Membuat penetapan lalu menaikkan statusnya seperti alur PBI-25/27 (dan PBI-32 untuk Selesai).
    private function pengiriman(
        LaporanPaceklik $laporan,
        string $nomor,
        int $liter,
        string $status,
        ?string $petugas,
        ?Carbon $waktu = null
    ): PenetapanBantuan {
        $penetapan = PenetapanBantuan::create([
            'laporan_id'           => $laporan->id,
            'nomor_surat_tugas'    => $nomor,
            'petugas_bpbd'         => 'Petugas Penetapan',
            'alokasi_tangki_liter' => $liter,
            'jadwal_distribusi'    => now()->addDay()->toDateString(),
            'status_bantuan'       => 'Aktif',
        ]);

        if ($status !== 'Aktif') {
            $penetapan->forceFill([
                'status_bantuan'     => $status === 'Dibatalkan' ? 'Dibatalkan' : 'Dalam Pengiriman',
                'diverifikasi_at'    => $status === 'Dibatalkan' ? null : ($waktu ?? now()),
                'petugas_verifikasi' => $status === 'Dibatalkan' ? null : $petugas,
            ])->save();
        }

        if ($status === 'Selesai') {
            $penetapan->forceFill(['status_bantuan' => 'Selesai'])->save();
        }

        return $penetapan->refresh();
    }

    private function dataContoh(): void
    {
        $rt = User::factory()->create(['role' => 'rt', 'name' => 'Ketua RT Antapani']);
        $antapani = $this->makeReport($rt, 'LP-PBI30-0001', 40);
        $cicaheum = $this->makeReport($rt, 'LP-PBI30-0002', 25);
        $arcamanik = $this->makeReport($rt, 'LP-PBI30-0003', 10);
        $batal = $this->makeReport($rt, 'LP-PBI30-0004', 99);
        $aktif = $this->makeReport($rt, 'LP-PBI30-0005', 77);

        // Dewi: 2 selesai (Antapani 10.000 + Cicaheum 5.000) + 1 dalam pengiriman (Antapani 5.000)
        $this->pengiriman($antapani, 'ST/PBI30/01', 10000, 'Selesai', 'Dewi Lestari', Carbon::parse('2026-12-01 08:00'));
        $this->pengiriman($cicaheum, 'ST/PBI30/02', 5000, 'Selesai', 'Dewi Lestari', Carbon::parse('2026-12-05 08:00'));
        $this->pengiriman($antapani, 'ST/PBI30/03', 5000, 'Dalam Pengiriman', 'Dewi Lestari', Carbon::parse('2026-12-10 08:00'));
        // Rudi: 1 selesai (Arcamanik 20.000)
        $this->pengiriman($arcamanik, 'ST/PBI30/04', 20000, 'Selesai', 'Rudi Hartono', Carbon::parse('2026-12-12 08:00'));
        // Tidak dihitung: dibatalkan dan belum diverifikasi
        $this->pengiriman($batal, 'ST/PBI30/05', 50000, 'Dibatalkan', null);
        $this->pengiriman($aktif, 'ST/PBI30/06', 50000, 'Aktif', null);
    }

    public function test_ringkasan_total_bantuan_tersalurkan(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $this->dataContoh();

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.rekap'))
            ->assertOk()
            ->assertViewHas('ringkasan', fn ($r) => $r['pengiriman'] === 4
                && $r['selesai'] === 3
                && $r['dalam_pengiriman'] === 1
                && $r['liter_tersalurkan'] === 35000
                && $r['liter_dikirim'] === 5000
                && $r['liter_total'] === 40000
                && $r['wilayah'] === 3
                && $r['kk'] === 75
                && $r['petugas'] === 2)
            ->assertSee('35.000 L')
            ->assertSee('+ 5.000 L masih dalam pengiriman');
    }

    public function test_rekap_per_petugas(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $this->dataContoh();

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.rekap'))
            ->assertOk()
            ->assertViewHas('rekapPetugas', function ($rekap) {
                $rudi = $rekap->firstWhere('petugas', 'Rudi Hartono');
                $dewi = $rekap->firstWhere('petugas', 'Dewi Lestari');

                return $rekap->count() === 2
                    // diurutkan dari air tersalurkan terbanyak
                    && $rekap[0]['petugas'] === 'Rudi Hartono'
                    && $rudi['pengiriman'] === 1 && $rudi['liter_tersalurkan'] === 20000 && $rudi['wilayah'] === 1
                    && $dewi['pengiriman'] === 3 && $dewi['selesai'] === 2 && $dewi['dalam_pengiriman'] === 1
                    && $dewi['liter_tersalurkan'] === 15000 && $dewi['liter_total'] === 20000
                    && $dewi['wilayah'] === 2 && $dewi['kk_terlayani'] === 65;
            })
            ->assertSeeInOrder(['Rekap per Petugas Verifikasi', 'Rudi Hartono', 'Dewi Lestari']);
    }

    public function test_rekap_per_wilayah(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $this->dataContoh();

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.rekap'))
            ->assertOk()
            ->assertViewHas('rekapWilayah', function ($rekap) {
                $antapani = $rekap->firstWhere('kode', 'LP-PBI30-0001');

                return $rekap->count() === 3
                    && $rekap->pluck('kode')->doesntContain('LP-PBI30-0004')
                    && $rekap->pluck('kode')->doesntContain('LP-PBI30-0005')
                    && $antapani['pengiriman'] === 2
                    && $antapani['liter_tersalurkan'] === 10000
                    && $antapani['liter_total'] === 15000
                    && $antapani['kk'] === 40
                    && $antapani['petugas'] === ['Dewi Lestari'];
            })
            ->assertSee('Alamat LP-PBI30-0001')
            ->assertDontSee('ST/PBI30/05')
            ->assertDontSee('Alamat LP-PBI30-0004');
    }

    public function test_filter_periode_tanggal_verifikasi(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $this->dataContoh();

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.rekap', ['dari' => '2026-12-04', 'sampai' => '2026-12-10']))
            ->assertOk()
            ->assertViewHas('adaFilter', true)
            ->assertViewHas('ringkasan', fn ($r) => $r['pengiriman'] === 2
                && $r['liter_tersalurkan'] === 5000
                && $r['liter_dikirim'] === 5000
                && $r['petugas'] === 1);
    }

    public function test_tanggal_terbalik_ditukar_dan_tanggal_tidak_valid_diabaikan(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $this->dataContoh();

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.rekap', ['dari' => '2026-12-10', 'sampai' => '2026-12-04']))
            ->assertOk()
            ->assertViewHas('dari', '2026-12-04')
            ->assertViewHas('ringkasan', fn ($r) => $r['pengiriman'] === 2);

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.rekap', ['dari' => '2026-02-31', 'sampai' => 'kemarin']))
            ->assertOk()
            ->assertViewHas('adaFilter', false)
            ->assertViewHas('ringkasan', fn ($r) => $r['pengiriman'] === 4);
    }

    public function test_pesan_kosong_saat_belum_ada_pengiriman(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.rekap'))
            ->assertOk()
            ->assertSee('Belum ada pengiriman terverifikasi')
            ->assertDontSee('Rekap per Petugas Verifikasi');
    }

    public function test_tautan_rekap_tampil_di_daftar_pengiriman(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.index'))
            ->assertOk()
            ->assertSee('href="' . route('bpbd.pengiriman.rekap') . '"', false);
    }

    public function test_ketua_rt_dan_tamu_tidak_bisa_membuka_rekap(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);

        $this->actingAs($rt)->get(route('bpbd.pengiriman.rekap'))->assertForbidden();

        auth()->logout();
        $this->get(route('bpbd.pengiriman.rekap'))->assertRedirect(route('login'));
    }
}