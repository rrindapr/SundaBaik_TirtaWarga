<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\LogStatusLaporan;
use App\Models\PenetapanBantuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// PBI-32: petugas BPBD menandai laporan Selesai setelah bantuan disalurkan.
class PenyelesaianBantuanTest extends TestCase
{
    use RefreshDatabase;

    private function buatLaporan(User $rt, int $status, string $kode = 'LP-PBI32-0001'): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Penyaluran ' . $kode,
            'jumlah_kk_terdampak' => 40,
            'status'              => $status,
            'tingkat_keparahan'   => 'Sedang',
            'diverifikasi_at'     => $status >= 2 ? now()->subDay() : null,
        ]);
    }

    private function tetapkan(LaporanPaceklik $laporan, string $status, string $nomor = 'ST/BPBD/PBI32/0001'): PenetapanBantuan
    {
        return PenetapanBantuan::create([
            'laporan_id'           => $laporan->id,
            'nomor_surat_tugas'    => $nomor,
            'petugas_bpbd'         => 'Admin BPBD',
            'alokasi_tangki_liter' => 10000,
            'jadwal_distribusi'    => now()->toDateString(),
            'status_bantuan'       => $status,
        ]);
    }

    public function test_bpbd_menandai_bantuan_selesai_dan_laporan_menjadi_selesai(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas BPBD']);
        $laporan = $this->buatLaporan($rt, 2);
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.selesai', $penetapan), ['konfirmasi' => true])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data'    => ['status' => 3, 'status_bantuan' => 'Selesai'],
            ]);

        $laporan->refresh();
        $this->assertSame(LaporanPaceklik::STATUS_SELESAI, $laporan->status);
        $this->assertNotNull($laporan->selesai_at);
        $this->assertSame('Selesai', $penetapan->fresh()->status_bantuan);
    }

    public function test_penyelesaian_tercatat_di_log_status_dengan_petugas(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas BPBD']);
        $laporan = $this->buatLaporan($rt, 2);
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.selesai', $penetapan), ['konfirmasi' => true])
            ->assertOk();

        $log = LogStatusLaporan::where('laporan_id', $laporan->id)
            ->where('status_lama', 2)
            ->where('status_baru', 3)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('Petugas BPBD', $log->petugas);
        $this->assertStringContainsString('ST/BPBD/PBI32/0001', (string) $log->keterangan);
    }

    public function test_tanpa_konfirmasi_penyelesaian_ditolak(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 2);
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.selesai', $penetapan), ['konfirmasi' => false])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['konfirmasi']);

        $this->assertSame(2, $laporan->fresh()->status);
        $this->assertSame('Dalam Pengiriman', $penetapan->fresh()->status_bantuan);
    }

    public function test_penetapan_yang_belum_diverifikasi_tidak_bisa_ditandai_selesai(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 1);
        $penetapan = $this->tetapkan($laporan, 'Aktif');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.selesai', $penetapan), ['konfirmasi' => true])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertSame(1, $laporan->fresh()->status);
        $this->assertSame('Aktif', $penetapan->fresh()->status_bantuan);
    }

    public function test_jika_laporan_belum_diverifikasi_perubahan_dibatalkan_seluruhnya(): void
    {
        // Data tidak konsisten: penetapan sudah Dalam Pengiriman, tetapi laporan masih Menunggu.
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 1);
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.selesai', $penetapan), ['konfirmasi' => true])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertSame(1, $laporan->fresh()->status);
        $this->assertSame('Dalam Pengiriman', $penetapan->fresh()->status_bantuan);
    }
        public function test_penyelesaian_ditolak_dengan_pesan_jelas_jika_laporan_belum_diverifikasi(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 1, 'LP-PBI32-0009');
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman', 'ST/BPBD/PBI32/0009');

        $response = $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.selesai', $penetapan), ['konfirmasi' => true])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertStringContainsString('pengecekan lapangan', $response->json('message'));
        $this->assertSame(LaporanPaceklik::STATUS_MENUNGGU, $laporan->fresh()->status);
    }

    public function test_ketua_rt_tidak_bisa_menandai_selesai(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->buatLaporan($rt, 2);
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        $this->actingAs($rt)
            ->postJson(route('bpbd.penetapan.selesai', $penetapan), ['konfirmasi' => true])
            ->assertForbidden();

        $this->assertSame(2, $laporan->fresh()->status);
    }

    public function test_endpoint_status_umum_tidak_bisa_menyelesaikan_laporan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 2);

        $this->actingAs($bpbd)
            ->patchJson(route('bpbd.laporan.status.update', $laporan), ['status_baru' => 3])
            ->assertStatus(422);

        $this->assertSame(2, $laporan->fresh()->status);
    }

    public function test_ketua_rt_melihat_langkah_bantuan_selesai(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 2, 'LP-PBI32-0002');
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.selesai', $penetapan), ['konfirmasi' => true])
            ->assertOk();

        $this->actingAs($rt)
            ->get(route('rt.laporan.show', $laporan->kode))
            ->assertOk()
            ->assertSee('Bantuan selesai')
            ->assertSee('Selesai');
    }

    public function test_halaman_penyaluran_menampilkan_tombol_tandai_selesai(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 2, 'LP-PBI32-0003');
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        $this->actingAs($bpbd)
            ->get(route('bpbd.penetapan.show', $penetapan))
            ->assertOk()
            ->assertSee('Tandai Bantuan Selesai Disalurkan')
            ->assertSee('name="konfirmasi"', false);
    }
}