{{-- PBI-35: Ketua RT melihat riwayat perubahan status laporannya (data dari log_status_laporan, PBI-34) --}}
@php
    $labelStatus = \App\Models\LaporanPaceklik::STATUS_LABELS;
    $kelasStatus = [1 => 'menunggu', 2 => 'diverifikasi', 3 => 'selesai'];

    // Terbaru di atas, supaya perkembangan terakhir langsung terlihat.
    $riwayat = $report->logStatus->reverse()->values();
@endphp

<section class="section" id="riwayat-status">
    <h2 class="section-title">Riwayat Perubahan Status</h2>

    @if ($riwayat->isEmpty())
        <p class="page-sub">Belum ada riwayat perubahan status untuk laporan ini.</p>
    @else
        <ol class="riwayat-status card">
            @foreach ($riwayat as $log)
                @php
                    $statusBaru = $labelStatus[$log->status_baru] ?? 'Tidak diketahui';
                    $statusLama = $log->status_lama !== null
                        ? ($labelStatus[$log->status_lama] ?? 'Tidak diketahui')
                        : null;

                    // Keterangan dari petugas kalau ada; kalau kosong pakai teks bawaan.
                    $judul = $log->keterangan
                        ?: ($statusLama === null ? 'Laporan dikirim' : 'Status diubah menjadi ' . $statusBaru);
                @endphp

                <li class="riwayat-item {{ $loop->first ? 'terbaru' : '' }}">
                    <span class="riwayat-node" aria-hidden="true"></span>

                    <div class="riwayat-isi">
                        <div class="riwayat-status-baris">
                            @if ($statusLama !== null)
                                <span class="pill {{ $kelasStatus[$log->status_lama] ?? '' }}">{{ $statusLama }}</span>
                                <span class="riwayat-panah" aria-hidden="true">→</span>
                            @endif
                            <span class="pill {{ $kelasStatus[$log->status_baru] ?? '' }}">{{ $statusBaru }}</span>

                            @if ($loop->first)
                                <span class="riwayat-tag">Terbaru</span>
                            @endif
                        </div>

                        <strong class="riwayat-judul">{{ $judul }}</strong>

                        <small class="riwayat-meta mono">
                            {{ $log->created_at->format('d/m/Y H.i') }}
                            @if ($log->petugas)
                                · {{ $log->petugas }}
                            @endif
                        </small>

                                               {{-- PBI-36: catatan dari petugas BPBD --}}
                        @if ($log->catatan)
                            <div class="riwayat-catatan">
                                <span class="riwayat-catatan-label">Catatan BPBD</span>
                                <p>{!! nl2br(e($log->catatan)) !!}</p>
                                @if ($log->catatan_oleh || $log->catatan_diubah_at)
                                    <small class="mono">
                                        {{ $log->catatan_oleh }}
                                        @if ($log->catatan_diubah_at)
                                            · {{ $log->catatan_diubah_at->format('d/m/Y H.i') }}
                                        @endif
                                    </small>
                                @endif
                            </div>
                        @endif

                        {{-- Titik sambung PBI-42 (foto bukti): tambahkan di bawah ini --}}
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</section>