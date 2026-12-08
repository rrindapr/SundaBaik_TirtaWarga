<?php

namespace App\Models\Concerns;

/**
 * PBI-27: pencatatan waktu dan nama petugas verifikasi bantuan.
 *
 * - Saat status_bantuan berubah menjadi "Dalam Pengiriman" (terverifikasi),
 *   diverifikasi_at dan petugas_verifikasi otomatis diisi jika belum terisi.
 * - Kolom diverifikasi_at dan petugas_verifikasi tidak masuk $fillable,
 *   sehingga tidak bisa dimanipulasi dari input mass-assignment.
 * - Nilai yang sudah tercatat tidak akan tertimpa oleh pembaruan status berikutnya
 *   (misalnya saat bantuan berubah menjadi "Selesai").
 */
trait CatatVerifikasiBantuan
{
    public static function bootCatatVerifikasiBantuan(): void
    {
        static::updating(function ($penetapan) {
            if ($penetapan->getRawOriginal('diverifikasi_at') !== null && $penetapan->isDirty('diverifikasi_at')) {
                $penetapan->diverifikasi_at = $penetapan->getOriginal('diverifikasi_at');
            }

            if ($penetapan->getRawOriginal('petugas_verifikasi') !== null && $penetapan->isDirty('petugas_verifikasi')) {
                $penetapan->petugas_verifikasi = $penetapan->getOriginal('petugas_verifikasi');
            }

            if ($penetapan->isDirty('status_bantuan') && $penetapan->status_bantuan === 'Dalam Pengiriman') {
                if (empty($penetapan->diverifikasi_at)) {
                    $penetapan->diverifikasi_at = now();
                }

                if (empty($penetapan->petugas_verifikasi)) {
                    $penetapan->petugas_verifikasi = auth()->user()?->name ?? $penetapan->petugas_bpbd;
                }
            }
        });
    }

    // Cast ditambahkan lewat trait agar model PenetapanBantuan tetap ringkas dan minim konflik.
    public function initializeCatatVerifikasiBantuan(): void
    {
        $this->mergeCasts(['diverifikasi_at' => 'datetime']);
    }
}