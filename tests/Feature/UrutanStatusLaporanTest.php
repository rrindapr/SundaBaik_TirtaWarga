<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// PBI-33: status laporan hanya boleh berubah sesuai urutan Menunggu → Diverifikasi → Selesai
class UrutanStatusLaporanTest extends TestCase
{
    use RefreshDatabase;

    private function buatLaporan(int $status = 1): LaporanPaceklik
    {
        $rt = User::factory()->create(['role' => 'rt']);

        return LaporanPaceklik::create([
            'user_id'             => $rt->id,
            'alamat'              => 'Jl. Contoh No. 1',
            'jumlah_kk_terdampak' => 10,
            'status'              => $status,
        ]);
    }

    private function ubahStatus(User $user, LaporanPaceklik $laporan, mixed $statusBaru)
    {
        return $this->actingAs($user)->patchJson(
            route('bpbd.laporan.status.update', $laporan),
            ['status_baru' => $statusBaru]
        );
    }

    private function bpbd(): User
    {
        return User::factory()->create(['role' => 'bpbd']);
    }

        public function test_menunggu_tidak_bisa_naik_ke_diverifikasi_lewat_endpoint_umum(): void
    {
        $laporan = $this->buatLaporan(1);

        $this->ubahStatus($this->bpbd(), $laporan, 2)
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $laporan->refresh();
        $this->assertSame(1, $laporan->status);
        $this->assertNull($laporan->diverifikasi_at);
    }

    public function test_model_tetap_mengizinkan_menunggu_ke_diverifikasi(): void
    {
        // Jalur resmi PBI-31 memanggil model langsung, jadi aturan urutan di model harus tetap berlaku.
        $laporan = $this->buatLaporan(1);

        $laporan->ubahStatus(LaporanPaceklik::STATUS_DIVERIFIKASI);

        $this->assertSame(2, $laporan->fresh()->status);
    }

        // PBI-32: Selesai hanya lewat menu penyaluran, tidak lewat endpoint status umum.
    public function test_status_selesai_tidak_bisa_diubah_lewat_endpoint_status(): void
    {
        $laporan = $this->buatLaporan(2);

        $this->ubahStatus($this->bpbd(), $laporan, 3)
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertSame(2, $laporan->fresh()->status);
        $this->assertNull($laporan->fresh()->selesai_at);
    }

    public function test_tidak_boleh_melompat_dari_menunggu_ke_selesai(): void
    {
        $laporan = $this->buatLaporan(1);

        $this->ubahStatus($this->bpbd(), $laporan, 3)
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertSame(1, $laporan->fresh()->status);
    }

    public function test_tidak_boleh_mundur_dari_diverifikasi_ke_menunggu(): void
    {
        $laporan = $this->buatLaporan(2);

        $this->ubahStatus($this->bpbd(), $laporan, 1)
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertSame(2, $laporan->fresh()->status);
    }

    public function test_tidak_boleh_mengubah_ke_status_yang_sama(): void
    {
        $laporan = $this->buatLaporan(1);

        $this->ubahStatus($this->bpbd(), $laporan, 1)->assertStatus(422);

        $this->assertSame(1, $laporan->fresh()->status);
    }

    public function test_laporan_selesai_tidak_bisa_diubah_lagi(): void
    {
        $bpbd = $this->bpbd();

        foreach ([1, 2, 3] as $tujuan) {
            $laporan = $this->buatLaporan(3);

            $this->ubahStatus($bpbd, $laporan, $tujuan)->assertStatus(422);

            $this->assertSame(3, $laporan->fresh()->status);
        }
    }

        public function test_pesan_error_menjelaskan_urutan_status(): void
    {
        $laporan = $this->buatLaporan(2);

        $this->ubahStatus($this->bpbd(), $laporan, 1)
            ->assertJsonPath('message', 'Status tidak bisa diubah dari Diverifikasi ke Menunggu. Status hanya boleh berubah sesuai urutan Menunggu → Diverifikasi → Selesai.');
    }

    public function test_nilai_status_di_luar_rentang_ditolak_validasi(): void
    {
        $laporan = $this->buatLaporan(1);
        $bpbd = $this->bpbd();

        $this->ubahStatus($bpbd, $laporan, 0)->assertStatus(422)->assertJsonValidationErrors('status_baru');
        $this->ubahStatus($bpbd, $laporan, 4)->assertStatus(422)->assertJsonValidationErrors('status_baru');

        $this->assertSame(1, $laporan->fresh()->status);
    }

    public function test_ketua_rt_tidak_bisa_mengubah_status(): void
    {
        $laporan = $this->buatLaporan(1);
        $rt = User::factory()->create(['role' => 'rt']);

        $this->ubahStatus($rt, $laporan, 2)->assertForbidden();

        $this->assertSame(1, $laporan->fresh()->status);
    }

    public function test_tamu_tidak_bisa_mengubah_status(): void
    {
        $laporan = $this->buatLaporan(1);

        $this->patchJson(route('bpbd.laporan.status.update', $laporan), ['status_baru' => 2])
            ->assertUnauthorized();

        $this->assertSame(1, $laporan->fresh()->status);
    }

    public function test_metode_model_menolak_perubahan_yang_melanggar_urutan(): void
    {
        $laporan = $this->buatLaporan(1);

        $this->assertSame(2, $laporan->statusBerikutnya());
        $this->assertTrue($laporan->bisaDiubahKe(2));
        $this->assertFalse($laporan->bisaDiubahKe(3));

        $this->expectException(\App\Exceptions\StatusLaporanTidakValidException::class);
        $laporan->ubahStatus(3);
    }
}