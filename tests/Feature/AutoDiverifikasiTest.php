<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\LogStatusLaporan;
use App\Models\PenetapanBantuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// PBI-31: status laporan otomatis menjadi Diverifikasi setelah BPBD memverifikasi bantuan.
class AutoDiverifikasiTest extends TestCase
{
    use RefreshDatabase;

    private function buatLaporan(User $rt, int $status = 1): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'kode'                => 'LP-PBI31-' . uniqid(),
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Auto Diverifikasi',
            'jumlah_kk_terdampak' => 30,
            'status'              => $status,
            'tingkat_keparahan'   => 'Kritis',
        ]);
    }

    private function tetapkan(LaporanPaceklik $laporan, string $status = 'Aktif'): PenetapanBantuan
    {
        return PenetapanBantuan::create([
            'laporan_id'           => $laporan->id,
            'nomor_surat_tugas'    => 'ST/BPBD/PBI31/' . uniqid(),
            'petugas_bpbd'         => 'Admin BPBD',
            'alokasi_tangki_liter' => 10000,
            'jadwal_distribusi'    => now()->addDays(2)->toDateString(),
            'status_bantuan'       => $status,
        ]);
    }

    private function verifikasi(User $bpbd, PenetapanBantuan $penetapan)
    {
        return $this->actingAs($bpbd)->postJson(
            route('bpbd.penetapan.verifikasi', $penetapan),
            ['laporan_id' => $penetapan->laporan_id, 'konfirmasi' => true]
        );
    }

    public function test_verifikasi_bantuan_otomatis_mengubah_status_laporan_menjadi_diverifikasi(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 1);
        $penetapan = $this->tetapkan($laporan);

        $this->verifikasi($bpbd, $penetapan)->assertOk();

        $laporan->refresh();
        $this->assertSame(LaporanPaceklik::STATUS_DIVERIFIKASI, $laporan->status);
        $this->assertNotNull($laporan->diverifikasi_at);
        $this->assertSame('Dalam Pengiriman', $penetapan->fresh()->status_bantuan);
    }

    public function test_perubahan_status_otomatis_tercatat_di_log_dengan_nomor_surat_tugas(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 1);
        $penetapan = $this->tetapkan($laporan);

        $this->verifikasi($bpbd, $penetapan)->assertOk();

        $log = LogStatusLaporan::where('laporan_id', $laporan->id)
            ->where('status_lama', 1)
            ->where('status_baru', 2)
            ->first();

        $this->assertNotNull($log);
        $this->assertStringContainsString($penetapan->nomor_surat_tugas, (string) $log->keterangan);
    }

    public function test_laporan_yang_sudah_diverifikasi_tidak_berubah_dan_tidak_dicatat_ulang(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 2);
        $penetapan = $this->tetapkan($laporan);
        $jumlahLogAwal = LogStatusLaporan::where('laporan_id', $laporan->id)->count();

        $this->verifikasi($bpbd, $penetapan)->assertOk();

        $this->assertSame(2, $laporan->fresh()->status);
        $this->assertSame($jumlahLogAwal, LogStatusLaporan::where('laporan_id', $laporan->id)->count());
    }

    public function test_laporan_yang_sudah_diproses_tidak_bisa_ditetapkan_lagi(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 2);

        $this->actingAs($bpbd)->postJson(route('bpbd.penetapan.store'), [
            'laporan_id'           => $laporan->id,
            'alokasi_tangki_liter' => 10000,
            'jadwal_distribusi'    => now()->addDay()->toDateString(),
            'konfirmasi'           => true,
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertSame(0, PenetapanBantuan::where('laporan_id', $laporan->id)->count());
    }
}