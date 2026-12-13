<?php

namespace Database\Seeders;

use App\Models\LaporanPaceklik;
use App\Models\LogStatusLaporan;
use App\Models\ReportNotification;
use Illuminate\Database\Seeder;

/**
 * PBI-40: data contoh notifikasi. Jalankan manual:
 *   php artisan db:seed --class=NotifikasiDemoSeeder
 * Tidak didaftarkan di DatabaseSeeder supaya tidak bentrok dengan anggota lain.
 * Notifikasi dibuat oleh StatusChangeObserver saat log perubahan status tercatat.
 */
class NotifikasiDemoSeeder extends Seeder
{
    public function run(): void
    {
        $laporan = LaporanPaceklik::whereNotNull('user_id')->where('status', '>=', 2)->get();

        foreach ($laporan as $item) {
            $langkah = [
                [1, 2, $item->diverifikasi_at, 'Laporan diverifikasi BPBD'],
                [2, 3, $item->selesai_at,      'Bantuan selesai disalurkan'],
            ];

            foreach ($langkah as [$lama, $baru, $waktu, $keterangan]) {
                if ($baru > (int) $item->status) {
                    continue;
                }

                $sudahAda = LogStatusLaporan::where('laporan_id', $item->id)
                    ->where('status_lama', $lama)
                    ->where('status_baru', $baru)
                    ->exists();

                if ($sudahAda) {
                    continue;
                }

                $log = new LogStatusLaporan([
                    'laporan_id'  => $item->id,
                    'status_lama' => $lama,
                    'status_baru' => $baru,
                    'keterangan'  => $keterangan,
                    'petugas'     => 'Admin BPBD Kota Bandung',
                ]);
                $log->created_at = $waktu ?? now();
                $log->updated_at = $waktu ?? now();
                $log->save(); // observer membuat notifikasinya
            }
        }

        // Supaya tampilan sudah/belum dibaca terlihat: tandai satu notifikasi tertua
        // per Ketua RT yang belum punya notifikasi terbaca.
        ReportNotification::orderBy('created_at')->get()
            ->groupBy('user_id')
            ->each(function ($kelompok) {
                if ($kelompok->whereNotNull('read_at')->isEmpty()) {
                    $kelompok->first()->update(['read_at' => now()]);
                }
            });
    }
}