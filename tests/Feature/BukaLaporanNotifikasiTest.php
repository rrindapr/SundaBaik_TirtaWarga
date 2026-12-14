<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\ReportNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-43: Ketua RT membuka detail laporan dari notifikasi.
 */
class BukaLaporanNotifikasiTest extends TestCase
{
    use RefreshDatabase;

    // Perubahan status memicu StatusChangeObserver sehingga notifikasi terbentuk.
    private function buatNotifikasi(User $rt, string $kode): ReportNotification
    {
        $laporan = LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Antapani Lama No. 12',
            'jumlah_kk_terdampak' => 42,
            'status'              => 1,
        ]);

        $laporan->update(['status' => 2]);

        return ReportNotification::where('laporan_id', $laporan->id)->firstOrFail();
    }

    public function test_membuka_notifikasi_mengarah_ke_detail_laporan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0001');

        $this->actingAs($rt)
            ->get(route('rt.notifikasi.buka', $notifikasi->id))
            ->assertRedirect(route('rt.laporan.show', 'LP-TES-0001'));
    }

    public function test_halaman_detail_laporan_tampil_setelah_notifikasi_dibuka(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0002');

        $this->actingAs($rt)
            ->followingRedirects()
            ->get(route('rt.notifikasi.buka', $notifikasi->id))
            ->assertOk()
            ->assertSee('LP-TES-0002')
            ->assertSee('Jl. Antapani Lama No. 12');
    }

    public function test_notifikasi_yang_dibuka_otomatis_ditandai_sudah_dibaca(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0003');
        $this->assertNull($notifikasi->read_at);

        $this->actingAs($rt)->get(route('rt.notifikasi.buka', $notifikasi->id));

        $this->assertNotNull($notifikasi->fresh()->read_at);
    }

    public function test_membuka_notifikasi_yang_sudah_dibaca_tidak_mengubah_waktu_baca(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0004');
        $notifikasi->update(['read_at' => now()->subHour()]);
        $waktuAwal = $notifikasi->fresh()->read_at;

        $this->actingAs($rt)->get(route('rt.notifikasi.buka', $notifikasi->id));

        $this->assertTrue($waktuAwal->equalTo($notifikasi->fresh()->read_at));
    }

    public function test_ketua_rt_tidak_bisa_membuka_notifikasi_milik_rt_lain(): void
    {
        $rtA = User::factory()->create(['role' => 'rt']);
        $rtB = User::factory()->create(['role' => 'rt']);
        $milikB = $this->buatNotifikasi($rtB, 'LP-TES-B001');

        $this->actingAs($rtA)
            ->get(route('rt.notifikasi.buka', $milikB->id))
            ->assertNotFound();

        $this->assertNull($milikB->fresh()->read_at);
    }

    public function test_notifikasi_yang_tidak_ada_menghasilkan_404(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);

        $this->actingAs($rt)
            ->get(route('rt.notifikasi.buka', 9999))
            ->assertNotFound();
    }

    public function test_daftar_notifikasi_memuat_tautan_ke_detail_laporan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0005');

        $this->actingAs($rt)
            ->get(route('rt.notifikasi.index'))
            ->assertSee(route('rt.notifikasi.buka', $notifikasi->id))
            ->assertSee('Lihat detail laporan');
    }

    public function test_petugas_bpbd_tidak_bisa_membuka_notifikasi_rt(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0006');

        $this->actingAs($bpbd)
            ->get(route('rt.notifikasi.buka', $notifikasi->id))
            ->assertForbidden();

        $this->assertNull($notifikasi->fresh()->read_at);
    }

    public function test_tamu_diarahkan_ke_halaman_login(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0007');

        $this->get(route('rt.notifikasi.buka', $notifikasi->id))
            ->assertRedirect(route('login'));
    }
}