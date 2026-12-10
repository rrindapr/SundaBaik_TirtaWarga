{{-- PBI-42: Ketua RT melihat hasil pengecekan lapangan petugas BPBD (data dari inspeksi_lapangan, PBI-31) --}}
@php
    $inspeksi = $report->inspeksi;
    $statusSaatIni = (int) $report->status;
    $kelasAkses = [
        'Dapat dilalui'       => 'rendah',
        'Sulit dilalui'       => 'sedang',
        'Tidak dapat dilalui' => 'kritis',
    ];

    // Alasan laporan ditandai Selesai: keterangan dari log status saat berubah ke Selesai (PBI-32/34).
    $logSelesai = $statusSaatIni === \App\Models\LaporanPaceklik::STATUS_SELESAI
        ? $report->logStatus->last(fn ($log) => (int) $log->status_baru === \App\Models\LaporanPaceklik::STATUS_SELESAI)
        : null;

    $adaKetidaksesuaian = $inspeksi && (! $inspeksi->alamat_sesuai || ! $inspeksi->jumlah_kk_sesuai);
@endphp

<section class="section" id="hasil-pengecekan">
    <h2 class="section-title">Hasil Pengecekan Lapangan</h2>

    @if ($statusSaatIni === \App\Models\LaporanPaceklik::STATUS_SELESAI)
        <div class="forward-note pengecekan-dasar">
            <span class="ico">@include('partials.icon', ['name' => 'check'])</span>
            <div>
                <strong>Laporan ditandai Selesai</strong>
                <small>
                    {{ $logSelesai?->keterangan ?: 'Bantuan air bersih telah disalurkan ke wilayah Anda.' }}
                    @if ($report->selesai_at)
                        <span class="mono">· {{ $report->selesai_at->format('d/m/Y H.i') }}</span>
                    @endif
                </small>
            </div>
        </div>
    @endif

    @if ($inspeksi)
        <dl class="detail-grid card">
            <div>
                <dt>Kondisi Akses Jalan</dt>
                <dd>
                    <span class="sev {{ $kelasAkses[$inspeksi->kondisi_akses] ?? 'sedang' }}">{{ $inspeksi->kondisi_akses }}</span>
                </dd>
            </div>
            <div>
                <dt>Alamat</dt>
                <dd>
                    <span class="cek {{ $inspeksi->alamat_sesuai ? 'ya' : 'tidak' }}">
                        {{ $inspeksi->alamat_sesuai ? 'Sesuai laporan' : 'Tidak sesuai' }}
                    </span>
                </dd>
            </div>
            <div>
                <dt>Jumlah KK</dt>
                <dd>
                    <span class="cek {{ $inspeksi->jumlah_kk_sesuai ? 'ya' : 'tidak' }}">
                        {{ $inspeksi->jumlah_kk_sesuai ? 'Sesuai laporan' : 'Tidak sesuai' }}
                    </span>
                    <small class="cell-note">Dilaporkan: {{ $report->jumlah_kk_terdampak }} KK</small>
                </dd>
            </div>
            <div>
                <dt>Waktu Pemeriksaan</dt>
                <dd class="mono">{{ $inspeksi->diperiksa_at->format('d/m/Y H.i') }}</dd>
            </div>
            <div class="wide">
                <dt>Catatan Petugas</dt>
                <dd class="pengecekan-catatan">{!! nl2br(e($inspeksi->catatan)) !!}</dd>
            </div>
            <div class="wide">
                <dt>Petugas Pemeriksa</dt>
                <dd>{{ $inspeksi->petugas }}</dd>
            </div>
        </dl>

        @if ($adaKetidaksesuaian)
            <p class="pengecekan-peringatan" role="note">
                Petugas menemukan data yang berbeda dari laporan Anda. Baca catatan petugas di atas untuk rinciannya.
            </p>
        @endif
    @elseif ($statusSaatIni === \App\Models\LaporanPaceklik::STATUS_MENUNGGU)
        <p class="page-sub">Pengecekan lapangan belum dilakukan. Hasilnya akan tampil di sini setelah petugas BPBD memeriksa wilayah Anda.</p>
    @else
        <p class="page-sub">Tidak ada data pengecekan lapangan yang tercatat untuk laporan ini.</p>
    @endif
</section>