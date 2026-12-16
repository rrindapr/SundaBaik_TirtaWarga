<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// PBI-15: BPBD memfilter Laporan Masuk berdasarkan status laporan.
class FilterStatusLaporanBpbdTest extends TestCase
{
    use RefreshDatabase;

    private User $bpbd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bpbd = User::factory()->create(['role' => 'bpbd']);
    }

    private function buatLaporan(string $kode, int $status = 1, int $kk = 10, string $keparahan = 'Sedang'): void
    {
        $rt = User::factory()->create(['role' => 'rt']);

        LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Alamat ' . $kode,
            'jumlah_kk_terdampak' => $kk,
            'status'              => $status,
            'tingkat_keparahan'   => $keparahan,
        ]);
    }

    private function buka(array $query = [])
    {
        return $this->actingAs($this->bpbd)
            ->get(route('bpbd.laporan.index', $query))
            ->assertOk();
    }

    private function daftarKode(array $query = []): array
    {
        return $this->buka($query)->viewData('daftarLaporan')->pluck('kode')->sort()->values()->all();
    }

    private function siapkanTigaStatus(): void
    {
        $this->buatLaporan('LP-TES-0001', 1);
        $this->buatLaporan('LP-TES-0002', 2);
        $this->buatLaporan('LP-TES-0003', 3);
    }

    public function test_filter_menunggu_hanya_menampilkan_laporan_menunggu(): void
    {
        $this->siapkanTigaStatus();

        $this->assertSame(['LP-TES-0001'], $this->daftarKode(['status' => 1]));
    }

    public function test_filter_diverifikasi_hanya_menampilkan_laporan_diverifikasi(): void
    {
        $this->siapkanTigaStatus();

        $this->assertSame(['LP-TES-0002'], $this->daftarKode(['status' => 2]));
    }

    public function test_filter_selesai_hanya_menampilkan_laporan_selesai(): void
    {
        $this->siapkanTigaStatus();

        $this->assertSame(['LP-TES-0003'], $this->daftarKode(['status' => 3]));
    }

    public function test_tanpa_filter_semua_status_tampil(): void
    {
        $this->siapkanTigaStatus();

        $this->assertSame(
            ['LP-TES-0001', 'LP-TES-0002', 'LP-TES-0003'],
            $this->daftarKode()
        );
        $this->assertSame(
            ['LP-TES-0001', 'LP-TES-0002', 'LP-TES-0003'],
            $this->daftarKode(['status' => ''])
        );
    }

    public function test_nilai_status_tidak_dikenal_diabaikan_dan_semua_tampil(): void
    {
        $this->siapkanTigaStatus();

        $semua = ['LP-TES-0001', 'LP-TES-0002', 'LP-TES-0003'];

        $this->assertSame($semua, $this->daftarKode(['status' => '99']));
        $this->assertSame($semua, $this->daftarKode(['status' => '0']));
        $this->assertSame($semua, $this->daftarKode(['status' => 'selesai']));
        $this->assertSame($semua, $this->daftarKode(['status' => ['2']]));
    }

    public function test_filter_status_digabung_dengan_urutan_kk(): void
    {
        $this->buatLaporan('LP-TES-0001', 1, 10);
        $this->buatLaporan('LP-TES-0002', 1, 50);
        $this->buatLaporan('LP-TES-0003', 1, 25);
        $this->buatLaporan('LP-TES-0004', 2, 99);

        $urut = $this->buka(['status' => 1, 'urutan' => 'kk_terbanyak'])
            ->viewData('daftarLaporan')
            ->pluck('kode')
            ->all();

        $this->assertSame(['LP-TES-0002', 'LP-TES-0003', 'LP-TES-0001'], $urut);
    }

    public function test_pesan_jika_tidak_ada_laporan_dengan_status_terpilih(): void
    {
        $this->buatLaporan('LP-TES-0001', 1);

        $this->buka(['status' => 3])
            ->assertSee('Tidak ada laporan yang cocok')
            ->assertDontSee('Belum ada laporan masuk')
            ->assertDontSee('LP-TES-0001')
            // form filter tetap tampil supaya petugas bisa mengganti status atau reset
            ->assertSee('name="status"', false);
    }

    public function test_pesan_belum_ada_laporan_jika_database_kosong(): void
    {
        $this->buka(['status' => 1])
            ->assertSee('Belum ada laporan masuk')
            ->assertDontSee('Tidak ada laporan yang cocok');
    }

    public function test_halaman_menampilkan_pilihan_status_dan_yang_terpilih(): void
    {
        $this->siapkanTigaStatus();

        $this->buka(['status' => 3])
            ->assertSee('Semua status')
            ->assertSee('<option value="3" selected>', false)
            ->assertDontSee('<option value="1" selected>', false)
            ->assertDontSee('<option value="2" selected>', false);
    }

    public function test_urutan_tetap_terpilih_saat_status_difilter(): void
    {
        $this->siapkanTigaStatus();

        $this->buka(['status' => 1, 'urutan' => 'kk_tersedikit'])
            ->assertSee('<option value="1" selected>', false)
            ->assertSee('<option value="kk_tersedikit" selected>', false);
    }

    public function test_ketua_rt_tidak_bisa_membuka_laporan_masuk_dengan_filter(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);

        $this->actingAs($rt)
            ->get(route('bpbd.laporan.index', ['status' => 1]))
            ->assertForbidden();
    }
}