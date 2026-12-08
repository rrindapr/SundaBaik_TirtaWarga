<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// PBI-25: verifikasi bantuan pada wilayah terpilih melalui dialog konfirmasi oleh BPBD
class VerifikasiBantuanTest extends TestCase
{
    use RefreshDatabase;

    private function makeReport(User $rt, string $kode = 'LP-PBI25-0001'): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Verifikasi ' . $kode,
            'jumlah_kk_terdampak' => 45,
            'keterangan'          => 'Kebutuhan air bersih mendesak.',
            'status'              => 1,
            'tingkat_keparahan'   => 'Kritis',
        ]);
    }

    private function tetapkan(
        LaporanPaceklik $laporan,
        string $nomor = 'ST/BPBD/PBI25/0001',
        string $status = 'Aktif'
    ): PenetapanBantuan {
        return PenetapanBantuan::create([
            'laporan_id'           => $laporan->id,
            'nomor_surat_tugas'    => $nomor,
            'petugas_bpbd'         => 'Admin BPBD',
            'alokasi_tangki_liter' => 10000,
            'jadwal_distribusi'    => now()->addDays(2)->toDateString(),
            'catatan_verifikasi'   => 'Titik kumpul di balai RT.',
            'status_bantuan'       => $status,
        ]);
    }

    public function test_halaman_detail_penetapan_aktif_menampilkan_tombol_dan_dialog_konfirmasi(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt', 'name' => 'Ketua RT Cicaheum']);
        $laporan = $this->makeReport($rt, 'LP-PBI25-0001');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI25/0001', 'Aktif');

        $this->actingAs($bpbd)
            ->get(route('bpbd.penetapan.show', $penetapan))
            ->assertOk()
            ->assertSee('id="btnBukaVerifikasi"', false)
            ->assertSee('id="verifikasiDialog"', false)
            ->assertSee('id="buktiVerifikasiDialog"', false)
            ->assertSee('id="verifikasiSetuju"', false)
            ->assertSee('Ya, verifikasi bantuan')
            ->assertSee('Jl. Verifikasi LP-PBI25-0001');
    }

    public function test_halaman_detail_penetapan_yang_sudah_diverifikasi_tidak_menampilkan_dialog(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->tetapkan($this->makeReport($rt, 'LP-PBI25-0002'), 'ST/BPBD/PBI25/0002', 'Dalam Pengiriman');

        $this->actingAs($bpbd)
            ->get(route('bpbd.penetapan.show', $penetapan))
            ->assertOk()
            ->assertSee('Bantuan wilayah ini sudah diverifikasi')
            ->assertDontSee('id="verifikasiDialog"', false);
    }

    public function test_bpbd_berhasil_memverifikasi_bantuan_melalui_dialog_konfirmasi(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas Verifikator BPBD']);
        $rt = User::factory()->create(['role' => 'rt', 'name' => 'Ketua RT Antapani']);
        $laporan = $this->makeReport($rt, 'LP-PBI25-0003');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI25/0003', 'Aktif');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
                'laporan_id'         => $laporan->id,
                'konfirmasi'         => true,
                'catatan_verifikasi' => 'Wilayah sesuai, tangki siap diberangkatkan.',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data'    => [
                    'penetapan_id'         => $penetapan->id,
                    'nomor_surat_tugas'    => 'ST/BPBD/PBI25/0003',
                    'kode_laporan'         => 'LP-PBI25-0003',
                    'alamat'               => 'Jl. Verifikasi LP-PBI25-0003',
                    'jumlah_kk_terdampak'  => 45,
                    'pelapor'              => 'Ketua RT Antapani',
                    'alokasi_tangki_liter' => 10000,
                    'petugas_verifikator'  => 'Petugas Verifikator BPBD',
                    'status_bantuan'       => 'Dalam Pengiriman',
                    'status_laporan'       => 'Diverifikasi',
                    'catatan_verifikasi'   => 'Wilayah sesuai, tangki siap diberangkatkan.',
                ],
            ])
            ->assertJsonStructure(['data' => ['waktu_verifikasi', 'jadwal_distribusi']]);

        $this->assertDatabaseHas('penetapan_bantuan', [
            'id'                 => $penetapan->id,
            'status_bantuan'     => 'Dalam Pengiriman',
            'catatan_verifikasi' => 'Wilayah sesuai, tangki siap diberangkatkan.',
        ]);

        $laporanTerbaru = $laporan->fresh();
        $this->assertSame(2, $laporanTerbaru->status);
        $this->assertNotNull($laporanTerbaru->diverifikasi_at);

        $this->assertDatabaseHas('log_status_laporan', [
            'laporan_id'  => $laporan->id,
            'status_lama' => 1,
            'status_baru' => 2,
            'petugas'     => 'Petugas Verifikator BPBD',
        ]);
    }

    public function test_verifikasi_ditolak_jika_konfirmasi_tidak_dicentang(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI25-0004');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI25/0004', 'Aktif');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
                'laporan_id' => $laporan->id,
                'konfirmasi' => false,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['konfirmasi'])
            ->assertJsonPath(
                'errors.konfirmasi.0',
                'Verifikasi belum dikonfirmasi. Centang pernyataan konfirmasi wilayah terlebih dahulu.'
            );

        $this->assertSame('Aktif', $penetapan->fresh()->status_bantuan);
        $this->assertSame(1, $laporan->fresh()->status);
    }

    public function test_verifikasi_ditolak_jika_wilayah_laporan_tidak_sesuai(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporanBenar = $this->makeReport($rt, 'LP-PBI25-0005');
        $laporanLain = $this->makeReport($rt, 'LP-PBI25-0006');
        $penetapan = $this->tetapkan($laporanBenar, 'ST/BPBD/PBI25/0005', 'Aktif');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
                'laporan_id' => $laporanLain->id,
                'konfirmasi' => true,
            ])
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Wilayah yang dipilih tidak sesuai dengan data penetapan bantuan.',
            ]);

        $this->assertSame('Aktif', $penetapan->fresh()->status_bantuan);
        $this->assertSame(1, $laporanBenar->fresh()->status);
    }

    public function test_verifikasi_kedua_pada_wilayah_yang_sudah_diverifikasi_ditolak(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI25-0007');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI25/0007', 'Aktif');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
                'laporan_id' => $laporan->id,
                'konfirmasi' => true,
            ])
            ->assertOk();

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
                'laporan_id' => $laporan->id,
                'konfirmasi' => true,
            ])
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Bantuan pada wilayah ini sudah diverifikasi sebelumnya.',
            ]);
    }

    public function test_penetapan_dibatalkan_tidak_dapat_diverifikasi(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI25-0008');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI25/0008', 'Dibatalkan');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
                'laporan_id' => $laporan->id,
                'konfirmasi' => true,
            ])
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Penetapan bantuan yang dibatalkan tidak dapat diverifikasi.',
            ]);
    }

    public function test_ketua_rt_tidak_bisa_memverifikasi_bantuan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI25-0009');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI25/0009', 'Aktif');

        $this->actingAs($rt)
            ->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
                'laporan_id' => $laporan->id,
                'konfirmasi' => true,
            ])
            ->assertForbidden();

        $this->assertSame('Aktif', $penetapan->fresh()->status_bantuan);
    }

    public function test_tamu_tidak_bisa_memverifikasi_bantuan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI25-0010');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI25/0010', 'Aktif');

        $this->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
            'laporan_id' => $laporan->id,
            'konfirmasi' => true,
        ])->assertUnauthorized();

        $this->assertSame('Aktif', $penetapan->fresh()->status_bantuan);
    }

    public function test_verifikasi_penetapan_tidak_ditemukan_menghasilkan_404(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);

        $this->actingAs($bpbd)
            ->postJson('/bpbd/penetapan/99999/verifikasi', [
                'konfirmasi' => true,
            ])
            ->assertNotFound();
    }
}