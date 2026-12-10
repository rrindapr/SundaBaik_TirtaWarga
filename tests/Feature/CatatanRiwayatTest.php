<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\LogStatusLaporan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-36: petugas BPBD menambah dan mengubah catatan pada entri riwayat status
 * agar Ketua RT memahami kondisi di balik status tersebut.
 */
class CatatanRiwayatTest extends TestCase
{
    use RefreshDatabase;

    private function buatLaporan(User $rt, string $kode): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Contoh No. 1',
            'jumlah_kk_terdampak' => 10,
            'status'              => 1,
        ]);
    }

    private function logPertama(LaporanPaceklik $laporan): LogStatusLaporan
    {
        return $laporan->logStatus()->firstOrFail();
    }

    public function test_bpbd_bisa_menambah_catatan_dan_rt_melihatnya(): void
    {
        $rt   = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Petugas Asep']);
        $laporan = $this->buatLaporan($rt, 'LP-TES-3601');
        $log = $this->logPertama($laporan);

        $this->actingAs($bpbd)
            ->patch(route('bpbd.riwayat.catatan.update', $log), ['catatan' => 'Menunggu jadwal tangki dari depo.'])
            ->assertRedirect()
            ->assertSessionHas('catatan_sukses');

        $log->refresh();
        $this->assertSame('Menunggu jadwal tangki dari depo.', $log->catatan);
        $this->assertSame('Petugas Asep', $log->catatan_oleh);
        $this->assertNotNull($log->catatan_diubah_at);

        $this->actingAs($rt)
            ->get(route('rt.laporan.show', 'LP-TES-3601'))
            ->assertOk()
            ->assertSee('Catatan BPBD')
            ->assertSee('Menunggu jadwal tangki dari depo.')
            ->assertSee('Petugas Asep');
    }

    public function test_bpbd_bisa_mengubah_catatan(): void
    {
        $rt   = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $log  = $this->logPertama($this->buatLaporan($rt, 'LP-TES-3602'));

        $this->actingAs($bpbd)->patch(route('bpbd.riwayat.catatan.update', $log), ['catatan' => 'Catatan lama']);
        $this->actingAs($bpbd)->patch(route('bpbd.riwayat.catatan.update', $log), ['catatan' => 'Catatan baru'])
            ->assertSessionHas('catatan_sukses', 'Catatan pada riwayat diperbarui.');

        $this->assertSame('Catatan baru', $log->fresh()->catatan);
    }

    public function test_catatan_dikosongkan_berarti_dihapus(): void
    {
        $rt   = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $log  = $this->logPertama($this->buatLaporan($rt, 'LP-TES-3603'));

        $this->actingAs($bpbd)->patch(route('bpbd.riwayat.catatan.update', $log), ['catatan' => 'Sementara']);
        $this->actingAs($bpbd)->patch(route('bpbd.riwayat.catatan.update', $log), ['catatan' => '   ']);

        $log->refresh();
        $this->assertNull($log->catatan);
        $this->assertNull($log->catatan_oleh);
        $this->assertNull($log->catatan_diubah_at);
    }

    public function test_catatan_lebih_dari_500_karakter_ditolak(): void
    {
        $rt   = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $log  = $this->logPertama($this->buatLaporan($rt, 'LP-TES-3604'));

        $this->actingAs($bpbd)
            ->patch(route('bpbd.riwayat.catatan.update', $log), ['catatan' => str_repeat('a', 501)])
            ->assertSessionHasErrors(['catatan'], null, 'catatan_' . $log->id);

        $this->assertNull($log->fresh()->catatan);
    }

    public function test_menyimpan_catatan_tidak_mengubah_status_atau_menambah_riwayat(): void
    {
        $rt   = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $laporan = $this->buatLaporan($rt, 'LP-TES-3605');
        $log = $this->logPertama($laporan);
        $keteranganAsli = $log->keterangan;

        $this->actingAs($bpbd)->patch(route('bpbd.riwayat.catatan.update', $log), ['catatan' => 'Catatan saja']);

        $this->assertSame(1, (int) $laporan->fresh()->status);
        $this->assertSame(1, LogStatusLaporan::where('laporan_id', $laporan->id)->count());
        $this->assertSame($keteranganAsli, $log->fresh()->keterangan);
    }

    public function test_rt_tidak_bisa_mengubah_catatan(): void
    {
        $rt  = User::factory()->create(['role' => 'rt']);
        $log = $this->logPertama($this->buatLaporan($rt, 'LP-TES-3606'));

        $this->actingAs($rt)
            ->patch(route('bpbd.riwayat.catatan.update', $log), ['catatan' => 'Coba-coba'])
            ->assertForbidden();

        $this->assertNull($log->fresh()->catatan);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $rt  = User::factory()->create(['role' => 'rt']);
        $log = $this->logPertama($this->buatLaporan($rt, 'LP-TES-3607'));

        $this->patch(route('bpbd.riwayat.catatan.update', $log), ['catatan' => 'Coba-coba'])
            ->assertRedirect(route('login'));
    }

    public function test_catatan_laporan_lain_tidak_terlihat_oleh_rt_lain(): void
    {
        $rtA  = User::factory()->create(['role' => 'rt']);
        $rtB  = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $this->buatLaporan($rtA, 'LP-TES-3608');
        $logB = $this->logPertama($this->buatLaporan($rtB, 'LP-TES-3609'));

        $this->actingAs($bpbd)->patch(route('bpbd.riwayat.catatan.update', $logB), ['catatan' => 'Rahasia laporan B']);

        $this->actingAs($rtA)
            ->get(route('rt.laporan.show', 'LP-TES-3608'))
            ->assertOk()
            ->assertDontSee('Rahasia laporan B');
    }

    public function test_catatan_di_riwayat_aman_dari_html(): void
    {
        $rt   = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $log  = $this->logPertama($this->buatLaporan($rt, 'LP-TES-3610'));

        $this->actingAs($bpbd)->patch(route('bpbd.riwayat.catatan.update', $log), ['catatan' => '<script>alert(1)</script>']);

        $this->actingAs($rt)
            ->get(route('rt.laporan.show', 'LP-TES-3610'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}