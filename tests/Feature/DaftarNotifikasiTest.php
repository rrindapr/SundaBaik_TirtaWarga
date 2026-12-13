<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\ReportNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-40: Daftar notifikasi Ketua RT.
 */
class DaftarNotifikasiTest extends TestCase
{
    use RefreshDatabase;

    // Perubahan status memicu StatusChangeObserver sehingga notifikasi terbentuk.
    private function buatNotifikasi(User $rt, string $kode, int $statusBaru = 2): ReportNotification
    {
        $laporan = LaporanPaceklik::create([
            'kode'                => $kode,
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Antapani Lama No. 12',
            'jumlah_kk_terdampak' => 42,
            'status'              => 1,
        ]);

        $laporan->update(['status' => $statusBaru]);

        return ReportNotification::where('laporan_id', $laporan->id)->firstOrFail();
    }

    public function test_ketua_rt_melihat_daftar_notifikasi_miliknya(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $this->buatNotifikasi($rt, 'LP-TES-0001');

        $this->actingAs($rt)
            ->get(route('rt.notifikasi.index'))
            ->assertOk()
            ->assertSee('LP-TES-0001')
            ->assertSee('diverifikasi BPBD')
            ->assertSee('Jl. Antapani Lama No. 12');
    }

    public function test_notifikasi_rt_lain_tidak_ikut_tampil(): void
    {
        $rtA = User::factory()->create(['role' => 'rt']);
        $rtB = User::factory()->create(['role' => 'rt']);
        $this->buatNotifikasi($rtA, 'LP-TES-A001');
        $this->buatNotifikasi($rtB, 'LP-TES-B001');

        $this->actingAs($rtA)
            ->get(route('rt.notifikasi.index'))
            ->assertSee('LP-TES-A001')
            ->assertDontSee('LP-TES-B001');
    }

    public function test_notifikasi_diurutkan_dari_yang_terbaru(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $lama = $this->buatNotifikasi($rt, 'LP-TES-LAMA');
        $this->buatNotifikasi($rt, 'LP-TES-BARU');

        $lama->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->actingAs($rt)
            ->get(route('rt.notifikasi.index'))
            ->assertSeeInOrder(['LP-TES-BARU', 'LP-TES-LAMA']);
    }

    public function test_menampilkan_pesan_kosong_jika_belum_ada_notifikasi(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);

        $this->actingAs($rt)
            ->get(route('rt.notifikasi.index'))
            ->assertOk()
            ->assertSee('Belum ada notifikasi');
    }

    public function test_notifikasi_belum_dibaca_dibedakan_dari_yang_sudah_dibaca(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $dibaca = $this->buatNotifikasi($rt, 'LP-TES-0010');
        $this->buatNotifikasi($rt, 'LP-TES-0011');
        $dibaca->update(['read_at' => now()]);

        $this->actingAs($rt)
            ->get(route('rt.notifikasi.index'))
            ->assertSee('1 belum dibaca')
            ->assertSee('class="notif-new"', false);
    }

    public function test_daftar_notifikasi_dipaginasi_sepuluh_per_halaman(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);

        foreach (range(1, 12) as $i) {
            $this->buatNotifikasi($rt, sprintf('LP-TES-P%03d', $i));
        }

        $this->actingAs($rt)
            ->get(route('rt.notifikasi.index'))
            ->assertSee('Menampilkan 1–10 dari 12 notifikasi');

        $this->actingAs($rt)
            ->get(route('rt.notifikasi.index', ['page' => 2]))
            ->assertSee('Menampilkan 11–12 dari 12 notifikasi');
    }

    public function test_petugas_bpbd_tidak_bisa_membuka_halaman_notifikasi_rt(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd']);

        $this->actingAs($bpbd)
            ->get(route('rt.notifikasi.index'))
            ->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_halaman_login(): void
    {
        $this->get(route('rt.notifikasi.index'))
            ->assertRedirect(route('login'));
    }
}