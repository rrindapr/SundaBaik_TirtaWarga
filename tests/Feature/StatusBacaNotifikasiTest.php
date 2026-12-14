<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\ReportNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-41: Ketua RT menandai notifikasi sudah atau belum dibaca.
 */
class StatusBacaNotifikasiTest extends TestCase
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

    public function test_notifikasi_bisa_ditandai_sudah_dibaca(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0001');
        $this->assertNull($notifikasi->read_at);

        $this->actingAs($rt)
            ->patch(route('rt.notifikasi.baca', $notifikasi->id))
            ->assertRedirect(route('rt.notifikasi.index'))
            ->assertSessionHas('notifikasi_sukses');

        $this->assertNotNull($notifikasi->fresh()->read_at);
    }

    public function test_notifikasi_bisa_ditandai_belum_dibaca(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0002');
        $notifikasi->update(['read_at' => now()]);

        $this->actingAs($rt)
            ->patch(route('rt.notifikasi.belum-baca', $notifikasi->id))
            ->assertRedirect(route('rt.notifikasi.index'))
            ->assertSessionHas('notifikasi_sukses');

        $this->assertNull($notifikasi->fresh()->read_at);
    }

    public function test_menandai_dibaca_dua_kali_tidak_mengubah_waktu_baca_pertama(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0003');

        $this->actingAs($rt)->patch(route('rt.notifikasi.baca', $notifikasi->id));
        $waktuPertama = $notifikasi->fresh()->read_at;

        $this->travel(5)->minutes();
        $this->actingAs($rt)->patch(route('rt.notifikasi.baca', $notifikasi->id));

        $this->assertTrue($waktuPertama->equalTo($notifikasi->fresh()->read_at));
    }

    public function test_ketua_rt_tidak_bisa_menandai_notifikasi_milik_rt_lain(): void
    {
        $rtA = User::factory()->create(['role' => 'rt']);
        $rtB = User::factory()->create(['role' => 'rt']);
        $milikB = $this->buatNotifikasi($rtB, 'LP-TES-B001');

        $this->actingAs($rtA)
            ->patch(route('rt.notifikasi.baca', $milikB->id))
            ->assertNotFound();

        $this->assertNull($milikB->fresh()->read_at);
    }

    public function test_notifikasi_yang_tidak_ada_menghasilkan_404(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);

        $this->actingAs($rt)
            ->patch(route('rt.notifikasi.baca', 9999))
            ->assertNotFound();
    }

    public function test_halaman_daftar_menampilkan_tombol_sesuai_status_baca(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $dibaca = $this->buatNotifikasi($rt, 'LP-TES-0010');
        $this->buatNotifikasi($rt, 'LP-TES-0011');
        $dibaca->update(['read_at' => now()]);

        $this->actingAs($rt)
            ->get(route('rt.notifikasi.index'))
            ->assertSee('Tandai sudah dibaca')
            ->assertSee('Tandai belum dibaca');
    }

    public function test_ringkasan_belum_dibaca_ikut_berubah_setelah_ditandai(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0020');

        $this->actingAs($rt)
            ->get(route('rt.notifikasi.index'))
            ->assertSee('1 belum dibaca');

        $this->actingAs($rt)->patch(route('rt.notifikasi.baca', $notifikasi->id));

        $this->actingAs($rt)
            ->get(route('rt.notifikasi.index'))
            ->assertSee('Semua sudah dibaca')
            ->assertDontSee('1 belum dibaca');
    }

    public function test_posisi_halaman_pagination_dipertahankan_setelah_menandai(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0030');

        $this->actingAs($rt)
            ->patch(route('rt.notifikasi.baca', $notifikasi->id), ['page' => 2])
            ->assertRedirect(route('rt.notifikasi.index', ['page' => 2]));
    }

    public function test_petugas_bpbd_tidak_bisa_menandai_notifikasi(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0040');

        $this->actingAs($bpbd)
            ->patch(route('rt.notifikasi.baca', $notifikasi->id))
            ->assertForbidden();

        $this->assertNull($notifikasi->fresh()->read_at);
    }

    public function test_tamu_diarahkan_ke_halaman_login(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $notifikasi = $this->buatNotifikasi($rt, 'LP-TES-0050');

        $this->patch(route('rt.notifikasi.baca', $notifikasi->id))
            ->assertRedirect(route('login'));
    }
}