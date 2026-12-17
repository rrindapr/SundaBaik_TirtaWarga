@extends('layouts.app')

@section('title', 'Pengiriman ' . $penetapan->nomor_surat_tugas)

@section('content')
    {{-- PBI-28: style dipisah agar tidak mengubah tirtawarga.css --}}
    <link rel="stylesheet" href="{{ asset('css/bpbd-penetapan.css') }}">
    <link rel="stylesheet" href="{{ asset('css/bpbd-penetapan-detail.css') }}">
    <link rel="stylesheet" href="{{ asset('css/bpbd-catatan-riwayat.css') }}">
    <link rel="stylesheet" href="{{ asset('css/bpbd-pengiriman.css') }}">

    @php
        $statusBantuanClasses = [
            'Dalam Pengiriman' => 'diverifikasi',
            'Selesai'          => 'selesai',
        ];
        $statusLaporanLabels  = \App\Models\LaporanPaceklik::STATUS_LABELS;
        $statusLaporanClasses = [1 => 'menunggu', 2 => 'diverifikasi', 3 => 'selesai'];
        $severityClasses = ['Kritis' => 'kritis', 'Sedang' => 'sedang', 'Rendah' => 'rendah'];
        $angka = fn ($nilai) => number_format((int) $nilai, 0, ',', '.');

        // PBI-27: data lama sebelum pencatatan verifikasi memakai nama petugas penetapan.
        $petugasVerifikasi = $penetapan->petugas_verifikasi ?? $penetapan->petugas_bpbd;
        $sudahSelesai = $penetapan->status_bantuan === 'Selesai';

        $langkah = [
            ['judul' => 'Ditetapkan',   'waktu' => $penetapan->created_at,      'petugas' => $penetapan->petugas_bpbd, 'selesai' => true],
            ['judul' => 'Diverifikasi', 'waktu' => $penetapan->diverifikasi_at, 'petugas' => $petugasVerifikasi,       'selesai' => true],
            ['judul' => 'Selesai disalurkan', 'waktu' => $waktuSelesai,         'petugas' => null,                     'selesai' => $sudahSelesai],
        ];
    @endphp

    <a href="{{ route('bpbd.pengiriman.index') }}" class="back-link">‹ Kembali ke Pengiriman Terverifikasi</a>

    <div class="page-head">
        <div>
            <h1 class="page-title mono">{{ $penetapan->nomor_surat_tugas }}</h1>
            <p class="page-sub">
                Diverifikasi {{ $penetapan->diverifikasi_at?->format('d/m/Y H.i') ?? '(waktu tidak tercatat)' }} oleh {{ $petugasVerifikasi }}
            </p>
        </div>
        <div class="pengiriman-aksi">
            <span class="pill pill-lg {{ $statusBantuanClasses[$penetapan->status_bantuan] ?? '' }}">
                {{ $penetapan->status_bantuan }}
            </span>
            <a href="{{ route('bpbd.penetapan.show', $penetapan) }}" class="btn-sm">Buka halaman penetapan</a>
            {{-- PBI-29: unduh hasil verifikasi sebagai dokumen administrasi --}}
            <a href="{{ route('bpbd.pengiriman.pdf', $penetapan) }}" class="btn-primary" download>@include('partials.icon', ['name' => 'export']) Unduh PDF</a>
        </div>
    </div>

    {{-- Alur pengiriman --}}
    <section class="section">
        <h2 class="section-title">Alur Pengiriman</h2>
        <div class="card tracker pengiriman-tracker" style="margin-top: 18px">
            <div class="steps">
                @foreach ($langkah as $index => $item)
                    @php
                        // Langkah terakhir yang sudah tercapai diberi penanda "current", sama seperti tracker di halaman RT.
                        $posisiSekarang = $sudahSelesai ? 2 : 1;
                        $kelasLangkah = $item['selesai'] ? 'done' . ($index === $posisiSekarang ? ' current' : '') : '';
                    @endphp
                    <div class="step {{ $kelasLangkah }}">
                        <span class="node">@if ($item['selesai'])<svg viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg>@endif</span>
                        <strong>{{ $item['judul'] }}</strong>
                        <small class="mono">
                            @if ($item['waktu'])
                                {{ $item['waktu']->format('d/m/Y H.i') }}
                            @elseif ($item['selesai'])
                                Waktu tidak tercatat
                            @else
                                Menunggu penyaluran
                            @endif
                        </small>
                        @if ($item['petugas'])
                            <small class="step-petugas">{{ $item['petugas'] }}</small>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Data pengiriman & verifikasi --}}
    <section class="section">
        <div class="section-head" style="margin-bottom: 0">
            <h2 class="section-title">Data Pengiriman</h2>
        </div>
        <dl class="detail-grid card">
            <div>
                <dt>No. Surat Tugas</dt>
                <dd class="mono">{{ $penetapan->nomor_surat_tugas }}</dd>
            </div>
            <div>
                <dt>Alokasi Air</dt>
                <dd class="mono">{{ $angka($penetapan->alokasi_tangki_liter) }} liter</dd>
            </div>
            <div>
                <dt>Jadwal Distribusi</dt>
                <dd class="mono">{{ $jadwal->format('d/m/Y') }}</dd>
            </div>
            <div>
                <dt>Status Bantuan</dt>
                <dd>{{ $penetapan->status_bantuan }}</dd>
            </div>
            <div>
                <dt>Tanggal Penetapan</dt>
                <dd class="mono">{{ $penetapan->created_at->format('d/m/Y H.i') }}</dd>
            </div>
            <div>
                <dt>Petugas Penetapan</dt>
                <dd>{{ $penetapan->petugas_bpbd }}</dd>
            </div>
            <div>
                <dt>Waktu Verifikasi</dt>
                <dd class="mono">{{ $penetapan->diverifikasi_at?->format('d/m/Y H.i') ?? '—' }}</dd>
            </div>
            <div>
                <dt>Petugas Verifikasi</dt>
                <dd>{{ $petugasVerifikasi }}</dd>
            </div>
            <div class="wide">
                <dt>Catatan Verifikasi</dt>
                <dd>{!! nl2br(e($penetapan->catatan_verifikasi ?: 'Tidak ada catatan.')) !!}</dd>
            </div>
        </dl>
    </section>

    {{-- Wilayah penerima (dari laporan paceklik) --}}
    <section class="section">
        <div class="section-head" style="margin-bottom: 0">
            <h2 class="section-title">Wilayah Penerima</h2>
        </div>
        <dl class="detail-grid card">
            <div>
                <dt>ID Laporan</dt>
                <dd class="mono">{{ $laporan->kode ?? '—' }}</dd>
            </div>
            <div>
                <dt>Warga Terdampak</dt>
                <dd class="mono">{{ $angka($laporan->jumlah_kk_terdampak ?? 0) }} KK</dd>
            </div>
            <div>
                <dt>Tingkat Keparahan</dt>
                <dd>
                    <span class="sev {{ $severityClasses[$laporan->tingkat_keparahan ?? ''] ?? 'sedang' }}">
                        {{ $laporan->tingkat_keparahan ?? 'Sedang' }}
                    </span>
                </dd>
            </div>
            <div>
                <dt>Status Laporan</dt>
                <dd>
                    <span class="pill {{ $statusLaporanClasses[$laporan->status ?? 0] ?? '' }}">
                        {{ $statusLaporanLabels[$laporan->status ?? 0] ?? 'Tidak diketahui' }}
                    </span>
                </dd>
            </div>
            <div class="wide">
                <dt>Alamat</dt>
                <dd>{{ $laporan->alamat ?? '—' }}</dd>
            </div>
            <div class="wide">
                <dt>Pelapor (Ketua RT)</dt>
                <dd>
                    {{ $laporan?->user?->name ?? 'Tidak diketahui' }}
                    @if ($laporan?->user?->email)
                        <small class="cell-note">{{ $laporan->user->email }}</small>
                    @endif
                </dd>
            </div>
            <div class="wide">
                <dt>Keterangan dari RT</dt>
                <dd>{{ $laporan?->keterangan ?: 'Tidak ada keterangan.' }}</dd>
            </div>
        </dl>
    </section>

    {{-- Hasil pengecekan lapangan (PBI-31) --}}
    <section class="section" id="pengecekan-lapangan">
        <div class="section-head" style="margin-bottom: 0">
            <h2 class="section-title">Hasil Pengecekan Lapangan</h2>
        </div>
        @if ($inspeksi)
            <dl class="detail-grid card">
                <div>
                    <dt>Kondisi Akses Jalan</dt>
                    <dd>{{ $inspeksi->kondisi_akses }}</dd>
                </div>
                <div>
                    <dt>Alamat Sesuai Laporan</dt>
                    <dd class="{{ $inspeksi->alamat_sesuai ? 'cek-ya' : 'cek-tidak' }}">{{ $inspeksi->alamat_sesuai ? 'Ya' : 'Tidak' }}</dd>
                </div>
                <div>
                    <dt>Jumlah KK Sesuai</dt>
                    <dd class="{{ $inspeksi->jumlah_kk_sesuai ? 'cek-ya' : 'cek-tidak' }}">{{ $inspeksi->jumlah_kk_sesuai ? 'Ya' : 'Tidak' }}</dd>
                </div>
                <div>
                    <dt>Diperiksa</dt>
                    <dd>
                        <span class="mono">{{ $inspeksi->diperiksa_at?->format('d/m/Y H.i') ?? '—' }}</span>
                        <small class="cell-note">{{ $inspeksi->petugas }}</small>
                    </dd>
                </div>
                <div class="wide">
                    <dt>Catatan Pengecekan</dt>
                    <dd>{!! nl2br(e($inspeksi->catatan)) !!}</dd>
                </div>
            </dl>
        @else
            <div class="detail-peta-kosong" style="margin-top: 18px">
                Pengecekan lapangan untuk pengiriman ini belum dicatat.
            </div>
        @endif
    </section>

    {{-- Riwayat status laporan (PBI-34) beserta catatan petugas (PBI-36), hanya baca --}}
    <section class="section" style="border-bottom: 0" id="riwayat-status">
        <h2 class="section-title">Riwayat Status Laporan</h2>
        @if ($laporan && $laporan->logStatus->isNotEmpty())
            <ol class="detail-log card pengiriman-log">
                @foreach ($laporan->logStatus as $log)
                    <li>
                        <span class="pill {{ $statusLaporanClasses[$log->status_baru] ?? '' }}">
                            {{ $statusLaporanLabels[$log->status_baru] ?? 'Tidak diketahui' }}
                        </span>
                        <div class="catatan-isi">
                            <strong>{{ $log->keterangan ?: 'Perubahan status' }}</strong>
                            <small class="mono">
                                {{ $log->created_at->format('d/m/Y H.i') }}
                                @if ($log->petugas)
                                    · {{ $log->petugas }}
                                @endif
                            </small>
                            @if ($log->catatan)
                                <div class="catatan-box">
                                    <span class="catatan-label">Catatan petugas</span>
                                    <p>{!! nl2br(e($log->catatan)) !!}</p>
                                </div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @else
            <p class="page-sub">Belum ada riwayat status.</p>
        @endif
    </section>
@endsection