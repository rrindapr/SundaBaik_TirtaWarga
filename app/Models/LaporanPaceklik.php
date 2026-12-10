<?php

namespace App\Models;

use App\Exceptions\StatusLaporanTidakValidException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LaporanPaceklik extends Model
{
    use HasFactory, \App\Models\Concerns\GeneratesKodeLaporan, \App\Models\Concerns\SetStatusAwalLaporan, \App\Models\Concerns\CatatLogStatusLaporan;
    use \App\Models\Concerns\CatatTanggalLapor;

    // PBI-33: urutan status Menunggu → Diverifikasi → Selesai.
    // STATUS_MENUNGGU berasal dari trait SetStatusAwalLaporan (nilai 1).
    public const STATUS_DIVERIFIKASI = 2;
    public const STATUS_SELESAI      = 3;

    public const STATUS_LABELS = [
        1 => 'Menunggu',
        2 => 'Diverifikasi',
        3 => 'Selesai',
    ];

    protected $table = 'laporan_paceklik';

    protected $fillable = [
        'kode',
        'user_id',
        'alamat',
        'jumlah_kk_terdampak',
        'keterangan',
        'status',
        'tingkat_keparahan',
    ];

    protected function casts(): array
    {
        return [
            'status'          => 'integer',
            'diverifikasi_at' => 'datetime',
            'selesai_at'      => 'datetime',
        ];
    }

    //ketua rt mengirim dokumen (pbi 10)
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    //penetapan bantuan (pbi 20)
    public function penetapanBantuan(): HasMany
    {
        return $this->hasMany(PenetapanBantuan::class, 'laporan_id');
    }

    //penetapan bantuan aktif (pbi 20)
    public function penetapanAktif(): HasOne
    {
        return $this->hasOne(PenetapanBantuan::class, 'laporan_id')->where('status_bantuan', 'Aktif');
    }
        //PBI-31: hasil pengecekan lapangan (satu per laporan)
    public function inspeksi(): HasOne
    {
        return $this->hasOne(InspeksiLapangan::class, 'laporan_id');
    }

    //PBI-33: status tingkat berikutnya, atau null jika sudah Selesai (tahap akhir)
    public function statusBerikutnya(): ?int
    {
        $status = (int) $this->status;

        return $status < self::STATUS_SELESAI ? $status + 1 : null;
    }

    //PBI-33: hanya boleh naik tepat satu tingkat (tidak melompat, tidak mundur, tidak sama)
    public function bisaDiubahKe(int $statusBaru): bool
    {
        return $this->statusBerikutnya() === $statusBaru;
    }

    //PBI-33: satu-satunya jalur resmi untuk mengubah status laporan dari fitur BPBD
    public function ubahStatus(int $statusBaru): void
    {
        if (! isset(self::STATUS_LABELS[$statusBaru])) {
            throw new StatusLaporanTidakValidException('Status yang dipilih tidak dikenal.');
        }

        $statusSaatIni = (int) $this->status;

        if ($statusSaatIni === self::STATUS_SELESAI) {
            throw new StatusLaporanTidakValidException(
                'Laporan ' . $this->kode . ' sudah Selesai dan tidak dapat diubah lagi.'
            );
        }

        if (! $this->bisaDiubahKe($statusBaru)) {
            throw new StatusLaporanTidakValidException(
                'Status tidak bisa diubah dari ' . self::STATUS_LABELS[$statusSaatIni]
                . ' ke ' . self::STATUS_LABELS[$statusBaru]
                . '. Status hanya boleh berubah sesuai urutan Menunggu → Diverifikasi → Selesai.'
            );
        }

        $this->status = $statusBaru;

        if ($statusBaru === self::STATUS_DIVERIFIKASI) {
                        $this->diverifikasi_at ??= now();
        }

        if ($statusBaru === self::STATUS_SELESAI) {
            $this->selesai_at = now();
        }

        $this->save();
    }
}