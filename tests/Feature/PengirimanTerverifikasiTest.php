<?php

namespace Tests\Feature;

use App\Models\InspeksiLapangan;
use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

// PBI-28: petugas BPBD melihat daftar dan detail pengiriman yang sudah diverifikasi
class PengirimanTerverifikasiTest extends TestCase
{
    use RefreshDatabase;

    private function makeReport(User $rt, string $kode, int $kk = 25): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Alamat ' . $kode,
            'jumlah_kk_terdampak' => $kk,
            'keterangan'          => 'Sumur warga kering.',
            'status'              => 1,
            'tingkat_keparahan'   => 'Kritis',
        ]);
    }

    private function tetapkan(LaporanPaceklik $laporan, string $nomor, int $liter = 10000): PenetapanBantuan
    {
        return PenetapanBantuan::create([
            'laporan_id'           => $laporan->id,
            'nomor_surat_tugas'    => $nomor,
            'petugas_bpbd'         => 'Petugas Penetapan',
            'alokasi_tangki_liter' => $liter,
            'jadwal_distribusi'    => now()->addDay()->toDateString(),
            'status_bantuan'       => 'Aktif',
        ]);
    }

    // Meniru hasil PBI-25/27: status menjadi Dalam Pengiriman, waktu & petugas verifikasi tercatat.
    private function verifikasi(PenetapanBantuan $penetapan, string $petugas = 'Petugas Verifikator', ?Carbon $waktu = null): PenetapanBantuan
    {
        $penetapan->forceFill([
            'status_bantuan'     => 'Dalam Pengiriman',
            'diverifikasi_at'    => $waktu ?? now(),
            'petugas_verifikasi' => $petugas,
        ])->save();

        return $penetapan->refresh();
    }

    private function selesaikan(PenetapanBantuan $penetapan): PenetapanBantuan
    {
        $penetapan->forceFill(['status_bantuan' => 'Selesai'])->save();

        return $penetapan->refresh();
    }

    public function test_bpbd_melihat_daftar_pengiriman_terverifikasi(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt', 'name' => 'Ketua RT Antapani']);
        $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0001'), 'ST/BPBD/PBI28/0001'), 'Budi Verifikator');

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.index'))
            ->assertOk()
            ->assertSee('ST/BPBD/PBI28/0001')
            ->assertSee('LP-PBI28-0001')
            ->assertSee('Alamat LP-PBI28-0001')
            ->assertSee('Ketua RT Antapani')
            ->assertSee('Budi Verifikator')
            ->assertSee('Dalam Pengiriman');
    }

    public function test_penetapan_belum_diverifikasi_dan_dibatalkan_tidak_muncul(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);

        $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0002'), 'ST/BPBD/PBI28/0002'));
        $this->selesaikan($this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0003'), 'ST/BPBD/PBI28/0003')));
        $this->tetapkan($this->makeReport($rt, 'LP-PBI28-0004'), 'ST/BPBD/PBI28/0004'); // masih Aktif
        $this->tetapkan($this->makeReport($rt, 'LP-PBI28-0005'), 'ST/BPBD/PBI28/0005')
            ->forceFill(['status_bantuan' => 'Dibatalkan'])->save();

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.index'))
            ->assertOk()
            ->assertSee('ST/BPBD/PBI28/0002')
            ->assertSee('ST/BPBD/PBI28/0003')
            ->assertDontSee('ST/BPBD/PBI28/0004')
            ->assertDontSee('ST/BPBD/PBI28/0005')
            ->assertViewHas('totalSemua', 2);
    }

    public function test_verifikasi_terbaru_tampil_paling_atas(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0006'), 'ST/BPBD/PBI28/LAMA'), 'Petugas A', now()->subDays(3));
        $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0007'), 'ST/BPBD/PBI28/BARU'), 'Petugas B', now());

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.index'))
            ->assertOk()
            ->assertSeeInOrder(['ST/BPBD/PBI28/BARU', 'ST/BPBD/PBI28/LAMA']);
    }

    public function test_filter_status_selesai(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0008'), 'ST/BPBD/PBI28/0008'));
        $this->selesaikan($this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0009'), 'ST/BPBD/PBI28/0009')));

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.index', ['status' => 'Selesai']))
            ->assertOk()
            ->assertSee('ST/BPBD/PBI28/0009')
            ->assertDontSee('ST/BPBD/PBI28/0008');
    }

    public function test_status_tidak_dikenal_dianggap_semua(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0010'), 'ST/BPBD/PBI28/0010'));

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.index', ['status' => 'Aktif']))
            ->assertOk()
            ->assertSee('ST/BPBD/PBI28/0010')
            ->assertViewHas('statusDipilih', null);
    }

    public function test_pencarian_berdasarkan_petugas_verifikasi(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0011'), 'ST/BPBD/PBI28/0011'), 'Siti Rahma');
        $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0012'), 'ST/BPBD/PBI28/0012'), 'Agus Salim');

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.index', ['cari' => 'Siti']))
            ->assertOk()
            ->assertSee('ST/BPBD/PBI28/0011')
            ->assertDontSee('ST/BPBD/PBI28/0012');
    }

    public function test_pencarian_berdasarkan_id_laporan(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0013'), 'ST/BPBD/PBI28/0013'));
        $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0014'), 'ST/BPBD/PBI28/0014'));

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.index', ['cari' => 'LP-PBI28-0014']))
            ->assertOk()
            ->assertSee('ST/BPBD/PBI28/0014')
            ->assertDontSee('ST/BPBD/PBI28/0013');
    }

    public function test_pesan_kosong_saat_belum_ada_pengiriman(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.index'))
            ->assertOk()
            ->assertSee('Belum ada pengiriman terverifikasi');
    }

    public function test_detail_menampilkan_dokumentasi_verifikasi(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt', 'name' => 'Ketua RT Sukamiskin']);
        $laporan = $this->makeReport($rt, 'LP-PBI28-0015', 42);
        $penetapan = $this->tetapkan($laporan, 'ST/BPBD/PBI28/0015', 15000);
        $penetapan->catatan_verifikasi = 'Armada tangki siap berangkat.';
        $penetapan->save();
        $this->verifikasi($penetapan, 'Rina Verifikator', Carbon::parse('2026-12-10 09:30:00'));

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.show', $penetapan))
            ->assertOk()
            ->assertSee('ST/BPBD/PBI28/0015')
            ->assertSee('LP-PBI28-0015')
            ->assertSee('Ketua RT Sukamiskin')
            ->assertSee('Rina Verifikator')
            ->assertSee('10/12/2026 09.30')
            ->assertSee('15.000 liter')
            ->assertSee('42 KK')
            ->assertSee('Armada tangki siap berangkat.')
            ->assertSee('Pengecekan lapangan untuk pengiriman ini belum dicatat.')
            ->assertSee('Laporan dikirim'); // riwayat status laporan (PBI-34)
    }

    public function test_detail_menampilkan_hasil_pengecekan_lapangan(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $laporan = $this->makeReport($rt, 'LP-PBI28-0016');
        $penetapan = $this->verifikasi($this->tetapkan($laporan, 'ST/BPBD/PBI28/0016'));

        InspeksiLapangan::create([
            'laporan_id'       => $laporan->id,
            'penetapan_id'     => $penetapan->id,
            'kondisi_akses'    => 'Sulit dilalui',
            'alamat_sesuai'    => true,
            'jumlah_kk_sesuai' => false,
            'catatan'          => 'Jalan menanjak, tangki kecil dipakai.',
            'petugas'          => 'Petugas Lapangan',
            'diperiksa_at'     => now(),
        ]);

        $this->actingAs($bpbd)
            ->get(route('bpbd.pengiriman.show', $penetapan))
            ->assertOk()
            ->assertSee('Sulit dilalui')
            ->assertSee('Jalan menanjak, tangki kecil dipakai.')
            ->assertSee('Petugas Lapangan')
            ->assertDontSee('Pengecekan lapangan untuk pengiriman ini belum dicatat.');
    }

    public function test_detail_pengiriman_yang_belum_diverifikasi_tidak_ditemukan(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $rt = User::factory()->create(['role' => 'rt']);
        $aktif = $this->tetapkan($this->makeReport($rt, 'LP-PBI28-0017'), 'ST/BPBD/PBI28/0017');
        $batal = $this->tetapkan($this->makeReport($rt, 'LP-PBI28-0018'), 'ST/BPBD/PBI28/0018');
        $batal->forceFill(['status_bantuan' => 'Dibatalkan'])->save();

        $this->actingAs($bpbd)->get(route('bpbd.pengiriman.show', $aktif))->assertNotFound();
        $this->actingAs($bpbd)->get(route('bpbd.pengiriman.show', $batal))->assertNotFound();
        $this->actingAs($bpbd)->get('/bpbd/pengiriman-terverifikasi/99999')->assertNotFound();
    }

    public function test_ketua_rt_tidak_bisa_membuka_halaman_pengiriman(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $penetapan = $this->verifikasi($this->tetapkan($this->makeReport($rt, 'LP-PBI28-0019'), 'ST/BPBD/PBI28/0019'));

        $this->actingAs($rt)->get(route('bpbd.pengiriman.index'))->assertForbidden();
        $this->actingAs($rt)->get(route('bpbd.pengiriman.show', $penetapan))->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('bpbd.pengiriman.index'))->assertRedirect(route('login'));
    }

    public function test_menu_verifikasi_pengiriman_mengarah_ke_daftar(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);

        $this->actingAs($bpbd)
            ->get(route('bpbd.dashboard'))
            ->assertOk()
            ->assertSee('href="' . route('bpbd.pengiriman.index') . '"', false);
    }
}