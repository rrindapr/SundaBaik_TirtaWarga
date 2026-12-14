<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

// PBI-24: mengubah atau membatalkan penetapan bantuan oleh petugas BPBD
class KelolaPenetapanTest extends TestCase
{
    use RefreshDatabase;

    private function makeReport(User $rt, string $kode = 'LP-PBI24-0001', int $status = 1): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Perbaikan ' . $kode,
            'jumlah_kk_terdampak' => 40,
            'keterangan'          => 'Sumur warga mengering.',
            'status'              => $status,
            'tingkat_keparahan'   => 'Kritis',
        ]);
    }

    private function tetapkan(
        LaporanPaceklik $laporan,
        string $nomor = 'ST/BPBD/PBI24/0001',
        string $status = 'Aktif'
    ): PenetapanBantuan {
        return PenetapanBantuan::create([
            'laporan_id'           => $laporan->id,
            'nomor_surat_tugas'    => $nomor,
            'petugas_bpbd'         => 'Admin BPBD',
            'alokasi_tangki_liter' => 5000,
            'jadwal_distribusi'    => now()->addDays(2)->toDateString(),
            'catatan_verifikasi'   => 'Catatan awal.',
            'status_bantuan'       => $status,
        ]);
    }

    public function test_halaman_detail_penetapan_aktif_menampilkan_tombol_dan_dialog_ubah_serta_batal(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0001'), 'ST/BPBD/PBI24/0001', 'Aktif');

        $this->actingAs($bpbd)
            ->get(route('bpbd.penetapan.show', $penetapan))
            ->assertOk()
            ->assertSee('id="btnUbahPenetapan"', false)
            ->assertSee('id="btnBatalPenetapan"', false)
            ->assertSee('id="ubahPenetapanDialog"', false)
            ->assertSee('id="batalPenetapanDialog"', false)
            ->assertSee('Ubah Penetapan')
            ->assertSee('Batalkan Penetapan');
    }

    public function test_halaman_detail_penetapan_selesai_dan_dibatalkan_tidak_menampilkan_dialog_kelola(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $selesai = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0002'), 'ST/BPBD/PBI24/0002', 'Selesai');
        $dibatalkan = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0003'), 'ST/BPBD/PBI24/0003', 'Dibatalkan');

        $this->actingAs($bpbd)
            ->get(route('bpbd.penetapan.show', $selesai))
            ->assertOk()
            ->assertDontSee('id="ubahPenetapanDialog"', false)
            ->assertDontSee('id="batalPenetapanDialog"', false);

        $this->actingAs($bpbd)
            ->get(route('bpbd.penetapan.show', $dibatalkan))
            ->assertOk()
            ->assertDontSee('id="ubahPenetapanDialog"', false)
            ->assertDontSee('id="batalPenetapanDialog"', false);
    }

    public function test_bpbd_berhasil_mengubah_penetapan_aktif(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas Koreksi BPBD']);
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0004'), 'ST/BPBD/PBI24/0004', 'Aktif');
        $jadwalBaru = now()->addDays(4)->toDateString();

        $this->actingAs($bpbd)
            ->putJson(route('bpbd.penetapan.update', $penetapan), [
                'alokasi_tangki_liter' => 15000,
                'jadwal_distribusi'    => $jadwalBaru,
                'catatan_verifikasi'   => 'Tambah jadi 3 tangki karena warga bertambah.',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data'    => [
                    'penetapan_id'         => $penetapan->id,
                    'nomor_surat_tugas'    => 'ST/BPBD/PBI24/0004',
                    'alokasi_tangki_liter' => 15000,
                    'jadwal_distribusi'    => Carbon::parse($jadwalBaru)->format('d/m/Y'),
                    'catatan_verifikasi'   => 'Tambah jadi 3 tangki karena warga bertambah.',
                    'status_bantuan'       => 'Aktif',
                    'diperbarui_oleh'      => 'Petugas Koreksi BPBD',
                ],
            ]);

        $this->assertDatabaseHas('penetapan_bantuan', [
            'id'                   => $penetapan->id,
            'alokasi_tangki_liter' => 15000,
            'jadwal_distribusi'    => $jadwalBaru,
            'catatan_verifikasi'   => 'Tambah jadi 3 tangki karena warga bertambah.',
            'status_bantuan'       => 'Aktif',
        ]);
    }

    public function test_bpbd_berhasil_mengubah_penetapan_dalam_pengiriman(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0005', 2), 'ST/BPBD/PBI24/0005', 'Dalam Pengiriman');
        $jadwalBaru = now()->addDays(3)->toDateString();

        $this->actingAs($bpbd)
            ->putJson(route('bpbd.penetapan.update', $penetapan), [
                'alokasi_tangki_liter' => 10000,
                'jadwal_distribusi'    => $jadwalBaru,
                'catatan_verifikasi'   => 'Jadwal diundur karena akses jalan banjir.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status_bantuan', 'Dalam Pengiriman');

        $this->assertDatabaseHas('penetapan_bantuan', [
            'id'                   => $penetapan->id,
            'alokasi_tangki_liter' => 10000,
            'jadwal_distribusi'    => $jadwalBaru,
            'status_bantuan'       => 'Dalam Pengiriman',
        ]);
    }

    public function test_ubah_penetapan_ditolak_jika_alokasi_atau_jadwal_tidak_valid(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0006'), 'ST/BPBD/PBI24/0006', 'Aktif');

        $this->actingAs($bpbd)
            ->putJson(route('bpbd.penetapan.update', $penetapan), [
                'alokasi_tangki_liter' => 500,
                'jadwal_distribusi'    => now()->subDay()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['alokasi_tangki_liter', 'jadwal_distribusi']);

        $this->assertSame(5000, (int) $penetapan->fresh()->alokasi_tangki_liter);
    }

    public function test_ubah_penetapan_ditolak_jika_status_selesai_atau_dibatalkan(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $selesai = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0007'), 'ST/BPBD/PBI24/0007', 'Selesai');
        $dibatalkan = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0008'), 'ST/BPBD/PBI24/0008', 'Dibatalkan');

        $payload = [
            'alokasi_tangki_liter' => 10000,
            'jadwal_distribusi'    => now()->addDays(2)->toDateString(),
        ];

        $this->actingAs($bpbd)
            ->putJson(route('bpbd.penetapan.update', $selesai), $payload)
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->actingAs($bpbd)
            ->putJson(route('bpbd.penetapan.update', $dibatalkan), $payload)
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_bpbd_berhasil_membatalkan_penetapan_aktif_dan_wilayah_bisa_ditetapkan_ulang(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas Pembatalan']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI24-0009');
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI24/0009', 'Aktif');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.batal', $penetapan), [
                'alasan_pembatalan' => 'Salah pilih wilayah, akan ditetapkan ulang.',
                'konfirmasi_batal'  => true,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data'    => [
                    'penetapan_id'      => $penetapan->id,
                    'nomor_surat_tugas' => 'ST/BPBD/PBI24/0009',
                    'status_bantuan'    => 'Dibatalkan',
                    'alasan_pembatalan' => 'Salah pilih wilayah, akan ditetapkan ulang.',
                    'dibatalkan_oleh'   => 'Petugas Pembatalan',
                ],
            ]);

        $penetapanBaru = $penetapan->fresh();
        $this->assertSame('Dibatalkan', $penetapanBaru->status_bantuan);
        $this->assertStringContainsString('Salah pilih wilayah, akan ditetapkan ulang.', $penetapanBaru->catatan_verifikasi);

        // Setelah dibatalkan, wilayah bisa ditetapkan ulang dari Laporan Masuk (PBI-20).
        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.store'), [
                'laporan_id'           => $laporan->id,
                'alokasi_tangki_liter' => 10000,
                'jadwal_distribusi'    => now()->addDays(2)->toDateString(),
                'konfirmasi'           => true,
            ])
            ->assertCreated();
    }

    public function test_membatalkan_penetapan_dalam_pengiriman_mengembalikan_status_laporan_dan_mencatat_log(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas Lapangan']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI24-0010', 2);
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI24/0010', 'Dalam Pengiriman');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.batal', $penetapan), [
                'alasan_pembatalan' => 'Kondisi lapangan sudah teratasi oleh PDAM setempat.',
                'konfirmasi_batal'  => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.status_bantuan', 'Dibatalkan');

        $this->assertSame('Dibatalkan', $penetapan->fresh()->status_bantuan);
        $this->assertSame(1, $laporan->fresh()->status);

        $this->assertDatabaseHas('log_status_laporan', [
            'laporan_id'  => $laporan->id,
            'status_lama' => 2,
            'status_baru' => 1,
            'petugas'     => 'Petugas Lapangan',
        ]);
    }

    public function test_batal_penetapan_ditolak_jika_alasan_kosong_atau_konfirmasi_tidak_dicentang(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0011'), 'ST/BPBD/PBI24/0011', 'Aktif');

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.batal', $penetapan), [
                'alasan_pembatalan' => '',
                'konfirmasi_batal'  => false,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['alasan_pembatalan', 'konfirmasi_batal']);

        $this->assertSame('Aktif', $penetapan->fresh()->status_bantuan);
    }

    public function test_batal_penetapan_ditolak_jika_status_selesai_atau_sudah_dibatalkan(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $selesai = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0012'), 'ST/BPBD/PBI24/0012', 'Selesai');
        $dibatalkan = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0013'), 'ST/BPBD/PBI24/0013', 'Dibatalkan');

        $payload = [
            'alasan_pembatalan' => 'Alasan uji pembatalan.',
            'konfirmasi_batal'  => true,
        ];

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.batal', $selesai), $payload)
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.batal', $dibatalkan), $payload)
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_ketua_rt_tidak_bisa_mengubah_atau_membatalkan_penetapan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0014'), 'ST/BPBD/PBI24/0014', 'Aktif');

        $this->actingAs($rt)
            ->putJson(route('bpbd.penetapan.update', $penetapan), [
                'alokasi_tangki_liter' => 10000,
                'jadwal_distribusi'    => now()->addDays(2)->toDateString(),
            ])
            ->assertForbidden();

        $this->actingAs($rt)
            ->postJson(route('bpbd.penetapan.batal', $penetapan), [
                'alasan_pembatalan' => 'Percobaan pembatalan oleh RT.',
                'konfirmasi_batal'  => true,
            ])
            ->assertForbidden();

        $this->assertSame('Aktif', $penetapan->fresh()->status_bantuan);
    }

    public function test_tamu_tidak_bisa_mengubah_atau_membatalkan_penetapan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->tetapkan($this->makeReport($rt, 'LP-PBI24-0015'), 'ST/BPBD/PBI24/0015', 'Aktif');

        $this->putJson(route('bpbd.penetapan.update', $penetapan), [
            'alokasi_tangki_liter' => 10000,
            'jadwal_distribusi'    => now()->addDays(2)->toDateString(),
        ])->assertUnauthorized();

        $this->postJson(route('bpbd.penetapan.batal', $penetapan), [
            'alasan_pembatalan' => 'Percobaan pembatalan oleh tamu.',
            'konfirmasi_batal'  => true,
        ])->assertUnauthorized();

        $this->assertSame('Aktif', $penetapan->fresh()->status_bantuan);
    }
}