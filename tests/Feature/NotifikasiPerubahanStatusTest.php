<?php

namespace Tests\Feature;

use App\Models\LaporanPaceklik;
use App\Models\PenetapanBantuan;
use App\Models\ReportNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotifikasiPerubahanStatusTest extends TestCase
{
    use RefreshDatabase;

    private function makeReport(User $rt, string $address = 'Jl. Antapani Lama No. 12, RT 05/RW 09'): LaporanPaceklik
    {
        return LaporanPaceklik::create([
            'user_id'             => $rt->id,
            'alamat'              => $address,
            'jumlah_kk_terdampak' => 42,
        ]);
    }

    public function test_laporan_baru_tidak_membuat_notifikasi(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);

        $this->makeReport($rt);

        $this->assertDatabaseCount('report_notifications', 0);
    }

    public function test_perubahan_status_membuat_satu_notifikasi(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $report = $this->makeReport($rt);

        $report->ubahStatus(LaporanPaceklik::STATUS_DIVERIFIKASI);

        $this->assertDatabaseCount('report_notifications', 1);
        $this->assertDatabaseHas('report_notifications', [
            'user_id'    => $rt->id,
            'laporan_id' => $report->id,
            'status'     => LaporanPaceklik::STATUS_DIVERIFIKASI,
            'read_at'    => null,
        ]);
    }

    public function test_perubahan_kolom_lain_tidak_membuat_notifikasi(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $report = $this->makeReport($rt);

        $report->alamat = 'Alamat yang sudah diperbaiki';
        $report->jumlah_kk_terdampak = 50;
        $report->save();

        $this->assertDatabaseCount('report_notifications', 0);
    }

    public function test_isi_pesan_diverifikasi_memuat_kode_alamat_dan_keterangan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $report = $this->makeReport($rt);

        $report->keteranganStatus = 'Diverifikasi setelah pengecekan lapangan';
        $report->ubahStatus(LaporanPaceklik::STATUS_DIVERIFIKASI);

        $notification = ReportNotification::firstOrFail();

        $this->assertSame("Laporan {$report->kode} diverifikasi BPBD", $notification->title);
        $this->assertStringContainsString('Jl. Antapani Lama No. 12, RT 05/RW 09', $notification->message);
        $this->assertStringContainsString('diverifikasi oleh BPBD', $notification->message);
        $this->assertStringContainsString('Keterangan BPBD: Diverifikasi setelah pengecekan lapangan', $notification->message);
    }

    public function test_isi_pesan_selesai(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $report = $this->makeReport($rt);

        $report->ubahStatus(LaporanPaceklik::STATUS_DIVERIFIKASI);
        $report->ubahStatus(LaporanPaceklik::STATUS_SELESAI);

        $this->assertDatabaseCount('report_notifications', 2);

        $latest = ReportNotification::orderByDesc('id')->firstOrFail();

        $this->assertSame("Bantuan untuk laporan {$report->kode} selesai disalurkan", $latest->title);
        $this->assertStringContainsString('telah selesai', $latest->message);
    }

    public function test_nama_petugas_bpbd_tercantum_di_pesan(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Admin BPBD']);
        $report = $this->makeReport($rt);

        $this->actingAs($bpbd);
        $report->ubahStatus(LaporanPaceklik::STATUS_DIVERIFIKASI);

        $this->assertStringContainsString('Petugas: Admin BPBD', ReportNotification::firstOrFail()->message);
    }

    public function test_notifikasi_hanya_dikirim_ke_pemilik_laporan(): void
    {
        $rtA = User::factory()->create(['role' => 'rt']);
        $rtB = User::factory()->create(['role' => 'rt']);
        $reportA = $this->makeReport($rtA);
        $this->makeReport($rtB, 'Jl. Sukamaju No. 15, RT 03/RW 04');

        $reportA->ubahStatus(LaporanPaceklik::STATUS_DIVERIFIKASI);

        $this->assertSame(1, ReportNotification::where('user_id', $rtA->id)->count());
        $this->assertSame(0, ReportNotification::where('user_id', $rtB->id)->count());
    }

    public function test_badge_notifikasi_rt_menampilkan_jumlah_belum_dibaca(): void
    {
        $rt = User::factory()->create(['role' => 'rt']);
        $report = $this->makeReport($rt);

        $report->ubahStatus(LaporanPaceklik::STATUS_DIVERIFIKASI);

        $this->actingAs($rt)
            ->get(route('rt.laporan.index'))
            ->assertOk()
            ->assertSee('<span class="count">1</span>', false);

        ReportNotification::query()->update(['read_at' => now()]);

        $this->actingAs($rt)
            ->get(route('rt.laporan.index'))
            ->assertDontSee('<span class="count">', false);
    }

    public function test_pengecekan_lapangan_bpbd_mengirim_notifikasi_ke_rt(): void
    {
        $bpbd = User::factory()->create(['role' => 'bpbd', 'name' => 'Admin BPBD']);
        $rt = User::factory()->create(['role' => 'rt']);
        $report = $this->makeReport($rt);

        $penetapan = PenetapanBantuan::create([
            'laporan_id'           => $report->id,
            'nomor_surat_tugas'    => 'ST/BPBD/UJI/00001',
            'petugas_bpbd'         => 'Admin BPBD',
            'alokasi_tangki_liter' => 5000,
            'jadwal_distribusi'    => now()->addDay()->toDateString(),
            'status_bantuan'       => 'Dalam Pengiriman',
        ]);

        $this->actingAs($bpbd)
            ->postJson(route('bpbd.penetapan.diverifikasi-laporan', $penetapan), [
                'kondisi_akses'    => 'Dapat dilalui',
                'alamat_sesuai'    => 1,
                'jumlah_kk_sesuai' => 1,
                'catatan'          => 'Akses jalan lancar untuk truk tangki.',
                'konfirmasi'       => 1,
            ])
            ->assertOk();

        $this->assertDatabaseHas('report_notifications', [
            'user_id'    => $rt->id,
            'laporan_id' => $report->id,
            'status'     => LaporanPaceklik::STATUS_DIVERIFIKASI,
        ]);
    }
}