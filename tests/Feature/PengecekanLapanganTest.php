<?php

namespace Tests\Feature;

use App\Models\InspeksiLapangan;
use App\Models\LaporanPaceklik;
use App\Models\LogStatusLaporan;
use App\Models\PenetapanBantuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// PBI-31: pengecekan lapangan lalu penandaan laporan Diverifikasi oleh petugas BPBD.
class PengecekanLapanganTest extends TestCase
{
    use RefreshDatabase;

    private function buatLaporan(User $rt, int $status = 1): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'kode'                => 'LP-PBI31-' . uniqid(),
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Pengecekan Lapangan',
            'jumlah_kk_terdampak' => 30,
            'status'              => $status,
            'tingkat_keparahan'   => 'Kritis',
        ]);
    }

    private function tetapkan(LaporanPaceklik $laporan, string $status = 'Aktif', string $nomor = 'ST/BPBD/PBI31/0001'): PenetapanBantuan
    {
        return PenetapanBantuan::create([
            'laporan_id'           => $laporan->id,
            'nomor_surat_tugas'    => $nomor,
            'petugas_bpbd'         => 'Admin BPBD',
            'alokasi_tangki_liter' => 10000,
            'jadwal_distribusi'    => now()->addDays(2)->toDateString(),
            'status_bantuan'       => $status,
        ]);
    }

    private function verifikasiBantuan(User $bpbd, PenetapanBantuan $penetapan)
    {
        return $this->actingAs($bpbd)->postJson(
            route('bpbd.penetapan.verifikasi', $penetapan),
            ['laporan_id' => $penetapan->laporan_id, 'konfirmasi' => true]
        );
    }

    private function dataPengecekan(array $ubah = []): array
    {
        return array_merge([
            'kondisi_akses'    => 'Dapat dilalui',
            'alamat_sesuai'    => true,
            'jumlah_kk_sesuai' => true,
            'catatan'          => 'Akses jalan sempit namun tangki dapat masuk.',
            'konfirmasi'       => true,
        ], $ubah);
    }

    private function periksa(User $user, PenetapanBantuan $penetapan, array $data)
    {
        return $this->actingAs($user)->postJson(
            route('bpbd.penetapan.diverifikasi-laporan', $penetapan),
            $data
        );
    }

    public function test_verifikasi_bantuan_tidak_mengubah_status_laporan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt);
        $penetapan = $this->tetapkan($laporan);

        $this->verifikasiBantuan($bpbd, $penetapan)->assertOk();

        $this->assertSame(LaporanPaceklik::STATUS_MENUNGGU, $laporan->fresh()->status);
        $this->assertSame('Dalam Pengiriman', $penetapan->fresh()->status_bantuan);
    }

    public function test_pengecekan_lapangan_menandai_laporan_diverifikasi(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt);
        $penetapan = $this->tetapkan($laporan);
        $this->verifikasiBantuan($bpbd, $penetapan)->assertOk();

        $this->periksa($bpbd, $penetapan, $this->dataPengecekan())
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data'    => ['status' => 2, 'status_label' => 'Diverifikasi'],
            ]);

        $laporan->refresh();
        $this->assertSame(LaporanPaceklik::STATUS_DIVERIFIKASI, $laporan->status);
        $this->assertNotNull($laporan->diverifikasi_at);
    }

    public function test_hasil_pengecekan_tersimpan_dengan_petugas_dan_waktu(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(14, 30));

        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas Pengecek']);
        $laporan = $this->buatLaporan($rt);
        $penetapan = $this->tetapkan($laporan);
        $this->verifikasiBantuan($bpbd, $penetapan)->assertOk();

        $this->periksa($bpbd, $penetapan, $this->dataPengecekan([
            'kondisi_akses'    => 'Sulit dilalui',
            'alamat_sesuai'    => false,
        ]))->assertOk();

        $inspeksi = InspeksiLapangan::where('laporan_id', $laporan->id)->first();
        $this->assertNotNull($inspeksi);
        $this->assertSame('Petugas Pengecek', $inspeksi->petugas);
        $this->assertSame('Sulit dilalui', $inspeksi->kondisi_akses);
        $this->assertFalse($inspeksi->alamat_sesuai);
        $this->assertTrue($inspeksi->jumlah_kk_sesuai);
        $this->assertSame('2026-12-08 14:30:00', $inspeksi->diperiksa_at->format('Y-m-d H:i:s'));
    }

    public function test_catatan_pengecekan_masuk_ke_log_status(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas Log']);
        $laporan = $this->buatLaporan($rt);
        $penetapan = $this->tetapkan($laporan, 'Aktif', 'ST/BPBD/PBI31/0002');
        $this->verifikasiBantuan($bpbd, $penetapan)->assertOk();

        $this->periksa($bpbd, $penetapan, $this->dataPengecekan())->assertOk();

        $log = LogStatusLaporan::where('laporan_id', $laporan->id)
            ->where('status_lama', 1)
            ->where('status_baru', 2)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('Petugas Log', $log->petugas);
        $this->assertStringContainsString('ST/BPBD/PBI31/0002', (string) $log->keterangan);
        $this->assertStringContainsString('Akses jalan sempit', (string) $log->keterangan);
    }

    public function test_catatan_terlalu_pendek_ditolak(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt);
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        $this->periksa($bpbd, $penetapan, $this->dataPengecekan(['catatan' => 'pendek']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['catatan']);

        $this->assertSame(LaporanPaceklik::STATUS_MENUNGGU, $laporan->fresh()->status);
        $this->assertDatabaseCount('inspeksi_lapangan', 0);
    }

    public function test_tanpa_konfirmasi_ditolak(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt);
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        $this->periksa($bpbd, $penetapan, $this->dataPengecekan(['konfirmasi' => false]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['konfirmasi']);

        $this->assertSame(LaporanPaceklik::STATUS_MENUNGGU, $laporan->fresh()->status);
    }

    public function test_penandaan_ditolak_jika_bantuan_belum_diverifikasi(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt);
        $penetapan = $this->tetapkan($laporan, 'Aktif');

        $this->periksa($bpbd, $penetapan, $this->dataPengecekan())
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertSame(LaporanPaceklik::STATUS_MENUNGGU, $laporan->fresh()->status);
        $this->assertDatabaseCount('inspeksi_lapangan', 0);
    }

    public function test_laporan_tidak_bisa_diperiksa_dua_kali(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt);
        $penetapan = $this->tetapkan($laporan, 'Aktif');
        $this->verifikasiBantuan($bpbd, $penetapan)->assertOk();

        $this->periksa($bpbd, $penetapan, $this->dataPengecekan())->assertOk();
        $this->periksa($bpbd, $penetapan, $this->dataPengecekan())
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertDatabaseCount('inspeksi_lapangan', 1);
        $this->assertSame(LaporanPaceklik::STATUS_DIVERIFIKASI, $laporan->fresh()->status);
    }

    public function test_ketua_rt_tidak_bisa_melakukan_pengecekan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->buatLaporan($rt);
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        $this->periksa($rt, $penetapan, $this->dataPengecekan())->assertForbidden();

        $this->assertSame(LaporanPaceklik::STATUS_MENUNGGU, $laporan->fresh()->status);
    }

    public function test_tamu_tidak_bisa_melakukan_pengecekan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->buatLaporan($rt);
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        $this->postJson(
            route('bpbd.penetapan.diverifikasi-laporan', $penetapan),
            $this->dataPengecekan()
        )->assertUnauthorized();

        $this->assertSame(LaporanPaceklik::STATUS_MENUNGGU, $laporan->fresh()->status);
    }

    public function test_alur_lengkap_pengecekan_lalu_penyaluran_selesai(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt);
        $penetapan = $this->tetapkan($laporan, 'Aktif');

        // Tahap 1: verifikasi bantuan (PBI-25). Laporan masih Menunggu.
        $this->verifikasiBantuan($bpbd, $penetapan)->assertOk();
        $this->assertSame(LaporanPaceklik::STATUS_MENUNGGU, $laporan->fresh()->status);

        // Tahap 2: penyaluran belum boleh selesai sebelum pengecekan (PBI-32 dan PBI-33).
        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.selesai', $penetapan), ['konfirmasi' => true])
            ->assertStatus(422);

        // Tahap 3: pengecekan lapangan dan penandaan Diverifikasi (PBI-31).
        $this->periksa($bpbd, $penetapan, $this->dataPengecekan())->assertOk();

        // Tahap 4: penyaluran selesai (PBI-32).
        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.selesai', $penetapan), ['konfirmasi' => true])
            ->assertOk();

        $this->assertSame(LaporanPaceklik::STATUS_SELESAI, $laporan->fresh()->status);
        $this->assertSame('Selesai', $penetapan->fresh()->status_bantuan);
    }

    public function test_form_pengecekan_tampil_saat_laporan_masih_menunggu(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt);
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        $this->actingAs($bpbd)
            ->get(route('bpbd.penetapan.show', $penetapan))
            ->assertOk()
            ->assertSee('Pengecekan Lapangan dan Penandaan Diverifikasi')
            ->assertSee('name="kondisi_akses"', false);
    }

    public function test_ringkasan_pengecekan_tampil_setelah_diverifikasi(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 2);
        $penetapan = $this->tetapkan($laporan, 'Dalam Pengiriman');

        InspeksiLapangan::create([
            'laporan_id'       => $laporan->id,
            'penetapan_id'     => $penetapan->id,
            'kondisi_akses'    => 'Dapat dilalui',
            'alamat_sesuai'    => true,
            'jumlah_kk_sesuai' => true,
            'catatan'          => 'Pengecekan sudah dilakukan di lokasi.',
            'petugas'          => 'Petugas Ringkasan',
            'diperiksa_at'     => now(),
        ]);

        $this->actingAs($bpbd)
            ->get(route('bpbd.penetapan.show', $penetapan))
            ->assertOk()
            ->assertSee('Pengecekan lapangan tercatat')
            ->assertSee('Petugas Ringkasan')
            ->assertDontSee('name="kondisi_akses"', false);
    }
}