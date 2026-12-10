<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// PBI-31: hasil pengecekan lapangan oleh petugas BPBD.
class InspeksiLapangan extends Model
{
    protected $table = 'inspeksi_lapangan';

    public const KONDISI_AKSES = ['Dapat dilalui', 'Sulit dilalui', 'Tidak dapat dilalui'];

    protected $fillable = [
        'laporan_id',
        'penetapan_id',
        'kondisi_akses',
        'alamat_sesuai',
        'jumlah_kk_sesuai',
        'catatan',
        'petugas',
        'diperiksa_at',
    ];

    protected function casts(): array
    {
        return [
            'alamat_sesuai'    => 'boolean',
            'jumlah_kk_sesuai' => 'boolean',
            'diperiksa_at'     => 'datetime',
        ];
    }

    public function laporan(): BelongsTo
    {
        return $this->belongsTo(LaporanPaceklik::class, 'laporan_id');
    }

    public function penetapan(): BelongsTo
    {
        return $this->belongsTo(PenetapanBantuan::class, 'penetapan_id');
    }
}