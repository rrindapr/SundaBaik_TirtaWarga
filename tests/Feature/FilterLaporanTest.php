<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// PBI-06: filter riwayat laporan Ketua RT berdasarkan rentang tanggal dan status.
class FilterLaporanTest extends TestCase
{
    use RefreshDatabase;

    private User $rt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rt = User::factory()->create(['role' => 'rt']);
    }

    private function buatLaporan(string $kode, string $tanggal, int $status = 1, ?User $pemilik = null): void
    {
        $laporan = new LaporanPaceklik([
            'kode'                => $kode,
            'user_id'             => ($pemilik ?? $this->rt)->id,
            'alamat'              => 'Alamat ' . $kode,
            'jumlah_kk_terdampak' => 10,
            'status'              => $status,
        ]);
        // tanggal_lapor tidak fillable, jadi diisi langsung.
        $laporan->tanggal_lapor = $tanggal;
        $laporan->save();
    }

    private function buka(array $filter)
    {
        return $this->actingAs($this->rt)->get(route('rt.laporan.index', $filter))->assertOk();
    }

    public function test_filter_berdasarkan_status(): void
    {
        $this->buatLaporan('LP-TES-0001', '2026-12-01 08:00:00', 1);
        $this->buatLaporan('LP-TES-0002', '2026-12-01 08:00:00', 2);

        $this->buka(['status' => 2])
            ->assertSee('LP-TES-0002')
            ->assertDontSee('LP-TES-0001');
    }

    public function test_rentang_tanggal_menyertakan_tanggal_batas(): void
    {
        $this->buatLaporan('LP-TES-0001', '2026-11-30 23:59:59');
        $this->buatLaporan('LP-TES-0002', '2026-12-01 00:00:00');
        $this->buatLaporan('LP-TES-0003', '2026-12-05 23:59:59');
        $this->buatLaporan('LP-TES-0004', '2026-12-06 00:00:00');

        $this->buka(['tanggal_dari' => '2026-12-01', 'tanggal_sampai' => '2026-12-05'])
            ->assertSee('LP-TES-0002')
            ->assertSee('LP-TES-0003')
            ->assertDontSee('LP-TES-0001')
            ->assertDontSee('LP-TES-0004');
    }

    public function test_filter_tanggal_dan_status_digabung(): void
    {
        $this->buatLaporan('LP-TES-0001', '2026-12-02 08:00:00', 3);
        $this->buatLaporan('LP-TES-0002', '2026-12-02 08:00:00', 1);
        $this->buatLaporan('LP-TES-0003', '2026-11-02 08:00:00', 3);

        $this->buka(['tanggal_dari' => '2026-12-01', 'status' => 3])
            ->assertSee('LP-TES-0001')
            ->assertDontSee('LP-TES-0002')
            ->assertDontSee('LP-TES-0003');
    }

    public function test_filter_tidak_menampilkan_laporan_rt_lain(): void
    {
        $rtLain = User::factory()->create(['role' => 'rt']);
        $this->buatLaporan('LP-TES-0001', '2026-12-02 08:00:00', 2, $rtLain);

        $this->buka(['status' => 2])->assertDontSee('LP-TES-0001');
    }

    public function test_pesan_jika_tidak_ada_laporan_yang_cocok(): void
    {
        $this->buatLaporan('LP-TES-0001', '2026-12-02 08:00:00', 1);

        $this->buka(['status' => 3])
            ->assertSee('Tidak ada laporan yang cocok')
            ->assertDontSee('Belum ada laporan');
    }

    public function test_rentang_terbalik_memunculkan_peringatan(): void
    {
        $this->buatLaporan('LP-TES-0001', '2026-12-02 08:00:00');

        $this->buka(['tanggal_dari' => '2026-12-05', 'tanggal_sampai' => '2026-12-01'])
            ->assertSee('Tanggal awal tidak boleh melebihi tanggal akhir')
            ->assertSee('LP-TES-0001');
    }

    public function test_nilai_filter_tidak_valid_diabaikan(): void
    {
        $this->buatLaporan('LP-TES-0001', '2026-12-02 08:00:00');

        $this->buka(['status' => '99', 'tanggal_dari' => '2026-02-31', 'tanggal_sampai' => ['x']])
            ->assertSee('LP-TES-0001');
    }

    public function test_filter_tetap_terbawa_saat_pindah_halaman(): void
    {
        for ($i = 1; $i <= 11; $i++) {
            $this->buatLaporan(sprintf('LP-TES-%04d', $i), '2026-12-02 08:00:00', 2);
        }

        $this->buka(['status' => 2])->assertSee('status=2&amp;page=2', false);
    }
}