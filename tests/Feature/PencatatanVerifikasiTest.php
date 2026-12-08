<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

// PBI-27: pencatatan waktu dan nama petugas verifikasi agar proses verifikasi terdokumentasi
class PencatatanVerifikasiTest extends TestCase
{
    use RefreshDatabase;

    private function makeReport(User $rt, string $kode = 'LP-PBI27-0001'): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Dokumentasi ' . $kode,
            'jumlah_kk_terdampak' => 30,
            'keterangan'          => 'Krisis air bersih.',
            'status'              => 1,
            'tingkat_keparahan'   => 'Kritis',
        ]);
    }

    private function tetapkan(
        LaporanPaceklik $laporan,
        string $nomor = 'ST/BPBD/PBI27/0001',
        string $petugasPenetap = 'Petugas Penetapan'
    ): PenetapanBantuan {
        return PenetapanBantuan::create([
            'laporan_id'           => $laporan->id,
            'nomor_surat_tugas'    => $nomor,
            'petugas_bpbd'         => $petugasPenetap,
            'alokasi_tangki_liter' => 10000,
            'jadwal_distribusi'    => now()->addDays(2)->toDateString(),
            'catatan_verifikasi'   => 'Catatan penetapan awal.',
            'status_bantuan'       => 'Aktif',
        ]);
    }

    public function test_penetapan_baru_belum_memiliki_waktu_dan_petugas_verifikasi(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->tetapkan($this->makeReport($rt, 'LP-PBI27-0001'));

        $this->assertNull($penetapan->fresh()->diverifikasi_at);
        $this->assertNull($penetapan->fresh()->petugas_verifikasi);
    }

    public function test_waktu_dan_nama_petugas_verifikasi_tercatat_saat_verifikasi_bantuan(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 14:30:00'));

        $petugasVerifikator = User::factory()->create(['role' => 'bpbd', 'name' => 'Rinda Verifikator BPBD']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI27-0002');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI27/0002', 'Petugas Penetap Awal');

        $this->actingAs($petugasVerifikator)
            ->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
                'laporan_id' => $laporan->id,
                'konfirmasi' => true,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data'    => [
                    'petugas_verifikasi'  => 'Rinda Verifikator BPBD',
                    'petugas_verifikator' => 'Rinda Verifikator BPBD',
                    'waktu_verifikasi'    => '08/12/2026 14.30',
                    'diverifikasi_at'     => Carbon::parse('2026-12-08 14:30:00')->toIso8601String(),
                ],
            ]);

        $this->assertDatabaseHas('penetapan_bantuan', [
            'id'                 => $penetapan->id,
            'petugas_bpbd'       => 'Petugas Penetap Awal',
            'petugas_verifikasi' => 'Rinda Verifikator BPBD',
            'diverifikasi_at'    => '2026-12-08 14:30:00',
            'status_bantuan'     => 'Dalam Pengiriman',
        ]);
    }

    public function test_input_waktu_dan_petugas_verifikasi_dari_request_diabaikan(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 15:45:00'));

        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas Asli BPBD']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI27-0003');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI27/0003');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
                'laporan_id'         => $laporan->id,
                'konfirmasi'         => true,
                'diverifikasi_at'    => '2020-01-01 00:00:00',
                'petugas_verifikasi' => 'Nama Palsu',
            ])
            ->assertOk();

        $this->assertDatabaseHas('penetapan_bantuan', [
            'id'                 => $penetapan->id,
            'petugas_verifikasi' => 'Petugas Asli BPBD',
            'diverifikasi_at'    => '2026-12-08 15:45:00',
        ]);
    }

    public function test_dokumentasi_verifikasi_tampil_di_halaman_detail_penetapan(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 16:10:00'));

        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Budi Verifikator']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI27-0004');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI27/0004');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
                'laporan_id' => $laporan->id,
                'konfirmasi' => true,
            ])
            ->assertOk();

        $this->actingAs($bpbd)
            ->get(route('bpbd.penetapan.show', $penetapan))
            ->assertOk()
            ->assertSee('Petugas Verifikasi')
            ->assertSee('Budi Verifikator')
            ->assertSee('Waktu Verifikasi')
            ->assertSee('08/12/2026 16.10');
    }

    public function test_waktu_dan_petugas_otomatis_tercatat_lewat_trait_saat_status_berubah(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 17:00:00'));

        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas Trait BPBD']);
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->tetapkan($this->makeReport($rt, 'LP-PBI27-0005'), 'ST/BPBD/PBI27/0005');

        $this->actingAs($bpbd);
        $penetapan->status_bantuan = 'Dalam Pengiriman';
        $penetapan->save();

        $this->assertDatabaseHas('penetapan_bantuan', [
            'id'                 => $penetapan->id,
            'petugas_verifikasi' => 'Petugas Trait BPBD',
            'diverifikasi_at'    => '2026-12-08 17:00:00',
        ]);
    }

    public function test_waktu_dan_petugas_verifikasi_tidak_berubah_saat_status_lanjut_ke_selesai(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 09:00:00'));

        $verifikator = User::factory()->create(['role' => 'bpbd', 'name' => 'Verifikator Pertama']);
        $petugasLain = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas Penyelesaian']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI27-0006');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI27/0006');

        $this->actingAs($verifikator)
            ->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
                'laporan_id' => $laporan->id,
                'konfirmasi' => true,
            ])
            ->assertOk();

        // Keesokan harinya status diperbarui ke Selesai oleh petugas lain.
        $this->travelTo(Carbon::parse('2026-12-09 13:00:00'));
        $this->actingAs($petugasLain);
        $penetapan->refresh();
        $penetapan->status_bantuan = 'Selesai';
        $penetapan->save();

        $this->assertDatabaseHas('penetapan_bantuan', [
            'id'                 => $penetapan->id,
            'status_bantuan'     => 'Selesai',
            'petugas_verifikasi' => 'Verifikator Pertama',
            'diverifikasi_at'    => '2026-12-08 09:00:00',
        ]);
    }

    public function test_verifikasi_gagal_tidak_mencatat_waktu_maupun_petugas_verifikasi(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI27-0007');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI27/0007');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.verifikasi', $penetapan), [
                'laporan_id' => $laporan->id,
                'konfirmasi' => false,
            ])
            ->assertStatus(422);

        $this->assertNull($penetapan->fresh()->diverifikasi_at);
        $this->assertNull($penetapan->fresh()->petugas_verifikasi);
    }

    public function test_penetapan_dibatalkan_tidak_mencatat_waktu_maupun_petugas_verifikasi(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->tetapkan($this->makeReport($rt, 'LP-PBI27-0008'), 'ST/BPBD/PBI27/0008');

        $this->actingAs($bpbd);
        $penetapan->status_bantuan = 'Dibatalkan';
        $penetapan->save();

        $this->assertNull($penetapan->fresh()->diverifikasi_at);
        $this->assertNull($penetapan->fresh()->petugas_verifikasi);
    }
}