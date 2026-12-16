<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// PBI-14: BPBD mengurutkan Laporan Masuk berdasarkan jumlah KK terdampak.
class UrutanLaporanKkTest extends TestCase
{
    use RefreshDatabase;

    private User $bpbd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bpbd = User::factory()->create(['role' => 'bpbd']);
    }

    private function buatLaporan(string $kode, int $kk, string $keparahan = 'Sedang'): void
    {
        $rt = User::factory()->create(['role' => 'rt']);

        LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Alamat ' . $kode,
            'jumlah_kk_terdampak' => $kk,
            'status'              => 1,
            'tingkat_keparahan'   => $keparahan,
        ]);
    }

    private function urutanKode(array $query = []): array
    {
        $laporan = $this->actingAs($this->bpbd)
            ->get(route('bpbd.laporan.index', $query))
            ->assertOk()
            ->viewData('daftarLaporan');

        return $laporan->pluck('kode')->all();
    }

    public function test_urut_kk_terbanyak_lebih_dulu(): void
    {
        $this->buatLaporan('LP-TES-0001', 10);
        $this->buatLaporan('LP-TES-0002', 50);
        $this->buatLaporan('LP-TES-0003', 25);

        $this->assertSame(
            ['LP-TES-0002', 'LP-TES-0003', 'LP-TES-0001'],
            $this->urutanKode(['urutan' => 'kk_terbanyak'])
        );
    }

    public function test_urut_kk_tersedikit_lebih_dulu(): void
    {
        $this->buatLaporan('LP-TES-0001', 10);
        $this->buatLaporan('LP-TES-0002', 50);
        $this->buatLaporan('LP-TES-0003', 25);

        $this->assertSame(
            ['LP-TES-0001', 'LP-TES-0003', 'LP-TES-0002'],
            $this->urutanKode(['urutan' => 'kk_tersedikit'])
        );
    }

    public function test_jumlah_kk_sama_dibedakan_oleh_keparahan(): void
    {
        $this->buatLaporan('LP-TES-0001', 30, 'Rendah');
        $this->buatLaporan('LP-TES-0002', 30, 'Kritis');
        $this->buatLaporan('LP-TES-0003', 30, 'Sedang');

        $this->assertSame(
            ['LP-TES-0002', 'LP-TES-0003', 'LP-TES-0001'],
            $this->urutanKode(['urutan' => 'kk_terbanyak'])
        );
    }

    public function test_tanpa_pilihan_urutan_tetap_memakai_urutan_bawaan_keparahan(): void
    {
        $this->buatLaporan('LP-TES-0001', 99, 'Rendah');
        $this->buatLaporan('LP-TES-0002', 5, 'Kritis');

        $this->assertSame(['LP-TES-0002', 'LP-TES-0001'], $this->urutanKode());
    }

    public function test_nilai_urutan_tidak_dikenal_memakai_urutan_bawaan(): void
    {
        $this->buatLaporan('LP-TES-0001', 99, 'Rendah');
        $this->buatLaporan('LP-TES-0002', 5, 'Kritis');

        $this->assertSame(
            ['LP-TES-0002', 'LP-TES-0001'],
            $this->urutanKode(['urutan' => 'asal'])
        );
        $this->assertSame(
            ['LP-TES-0002', 'LP-TES-0001'],
            $this->urutanKode(['urutan' => ['kk_terbanyak']])
        );
    }

    public function test_halaman_menampilkan_pilihan_urutan_dan_yang_terpilih(): void
    {
        $this->buatLaporan('LP-TES-0001', 10);

        $this->actingAs($this->bpbd)
            ->get(route('bpbd.laporan.index', ['urutan' => 'kk_terbanyak']))
            ->assertOk()
            ->assertSee('Jumlah KK terdampak: terbanyak')
            ->assertSee('Jumlah KK terdampak: tersedikit')
            ->assertSeeInOrder(['value="kk_terbanyak"', 'selected']);
    }

    public function test_ketua_rt_tidak_bisa_membuka_laporan_masuk(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);

        $this->actingAs($rt)
            ->get(route('bpbd.laporan.index', ['urutan' => 'kk_terbanyak']))
            ->assertForbidden();
    }
}