@extends('layouts.app')

@section('title', 'Pengiriman Terverifikasi')

@section('content')
    {{-- PBI-28: style dipisah agar tidak mengubah tirtawarga.css --}}
    <link rel="stylesheet" href="{{ asset('css/bpbd-penetapan.css') }}">
    <link rel="stylesheet" href="{{ asset('css/bpbd-pengiriman.css') }}">

    @php
        $statusClasses = [
            'Dalam Pengiriman' => 'diverifikasi',
            'Selesai'          => 'selesai',
        ];
        $severityClasses = ['Kritis' => 'kritis', 'Sedang' => 'sedang', 'Rendah' => 'rendah'];
        $angka = fn ($nilai) => number_format((int) $nilai, 0, ',', '.');
    @endphp

    <div class="page-head">
        <div>
            <h1 class="page-title">Pengiriman Terverifikasi</h1>
            <p class="page-sub">Daftar pengiriman bantuan air bersih yang sudah diverifikasi petugas BPBD.</p>
        </div>
        <div class="pengiriman-aksi">
            <span class="count-badge">{{ $totalSemua }} pengiriman terverifikasi</span>
            {{-- PBI-30: rekap per petugas dan wilayah --}}
            <a href="{{ route('bpbd.pengiriman.rekap') }}" class="btn-sm">Lihat rekap</a>
        </div>
    </div>

    {{-- Filter status --}}
    <nav class="tabs" aria-label="Filter status pengiriman">
        <a href="{{ route('bpbd.pengiriman.index', array_filter(['cari' => $cari])) }}"
           class="{{ $statusDipilih === null ? 'active' : '' }}">
            Semua <span class="tab-count">{{ $totalSemua }}</span>
        </a>
        @foreach ($daftarStatus as $status)
            <a href="{{ route('bpbd.pengiriman.index', array_filter(['status' => $status, 'cari' => $cari])) }}"
               class="{{ $statusDipilih === $status ? 'active' : '' }}">
                {{ $status }} <span class="tab-count">{{ $jumlahPerStatus[$status] ?? 0 }}</span>
            </a>
        @endforeach
    </nav>

    {{-- Pencarian --}}
    <form method="GET" action="{{ route('bpbd.pengiriman.index') }}" class="penetapan-search">
        @if ($statusDipilih)
            <input type="hidden" name="status" value="{{ $statusDipilih }}">
        @endif
        <input type="search" name="cari" value="{{ $cari }}" placeholder="Cari no. surat tugas, ID laporan, alamat, atau petugas…" aria-label="Cari pengiriman">
        <button type="submit" class="btn-sm">Cari</button>
        @if ($cari !== '')
            <a href="{{ route('bpbd.pengiriman.index', array_filter(['status' => $statusDipilih])) }}" class="link">Hapus pencarian</a>
        @endif
    </form>

    @if ($daftarPengiriman->isEmpty())
        <div class="empty">
            <div class="ico">@include('partials.icon', ['name' => 'check'])</div>
            @if ($totalSemua === 0)
                <h2>Belum ada pengiriman terverifikasi</h2>
                <p>Pengiriman akan muncul di sini setelah petugas memverifikasi bantuan dari halaman detail penetapan.</p>
            @else
                <h2>Tidak ada pengiriman yang cocok</h2>
                <p>Coba ubah filter status atau kata kunci pencarian.</p>
            @endif
        </div>
    @else
        <div class="card table-wrap" style="margin-top: 24px">
            <table class="data">
                <thead>
                    <tr>
                        <th>No. Surat Tugas</th>
                        <th>Wilayah</th>
                        <th>Terdampak</th>
                        <th>Alokasi &amp; Jadwal</th>
                        <th>Diverifikasi</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftarPengiriman as $pengiriman)
                        @php
                            $laporan = $pengiriman->laporan;
                            $jadwal = \Illuminate\Support\Carbon::parse($pengiriman->jadwal_distribusi);
                        @endphp
                        <tr id="pengiriman-{{ $pengiriman->id }}">
                            <td>
                                <div class="cell-stack">
                                    <a href="{{ route('bpbd.pengiriman.show', $pengiriman) }}" class="link-strong mono">{{ $pengiriman->nomor_surat_tugas }}</a>
                                    <small class="mono">Laporan {{ $laporan->kode ?? '—' }}</small>
                                </div>
                            </td>
                            <td class="cell-wrap">
                                {{ $laporan->alamat ?? '—' }}
                                <small class="cell-note">
                                    Pelapor: {{ $laporan?->user?->name ?? 'Tidak diketahui' }}
                                    @if ($laporan?->tingkat_keparahan)
                                        · <span class="sev {{ $severityClasses[$laporan->tingkat_keparahan] ?? 'sedang' }}">{{ $laporan->tingkat_keparahan }}</span>
                                    @endif
                                </small>
                            </td>
                            <td class="mono">{{ $angka($laporan->jumlah_kk_terdampak ?? 0) }} KK</td>
                            <td>
                                <div class="cell-stack">
                                    <span class="mono">{{ $angka($pengiriman->alokasi_tangki_liter) }} liter</span>
                                    <small class="mono">Distribusi {{ $jadwal->format('d/m/Y') }}</small>
                                </div>
                            </td>
                            <td>
                                {{-- PBI-27: data lama sebelum pencatatan verifikasi memakai nama petugas penetapan --}}
                                <div class="cell-stack">
                                    <span>{{ $pengiriman->petugas_verifikasi ?? $pengiriman->petugas_bpbd }}</span>
                                    <small class="mono">{{ $pengiriman->diverifikasi_at?->format('d/m/Y H.i') ?? '—' }}</small>
                                </div>
                            </td>
                            <td>
                                <span class="pill {{ $statusClasses[$pengiriman->status_bantuan] ?? '' }}">
                                    {{ $pengiriman->status_bantuan }}
                                </span>
                            </td>
                            <td><a href="{{ route('bpbd.pengiriman.show', $pengiriman) }}" class="link">Detail ›</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="pager">
            <span>Menampilkan {{ $daftarPengiriman->firstItem() }}–{{ $daftarPengiriman->lastItem() }} dari {{ $daftarPengiriman->total() }} pengiriman</span>
            @if ($daftarPengiriman->hasPages())
                <div class="pager-links">
                    @if ($daftarPengiriman->onFirstPage())
                        <span class="disabled">‹ Sebelumnya</span>
                    @else
                        <a href="{{ $daftarPengiriman->previousPageUrl() }}">‹ Sebelumnya</a>
                    @endif

                    <span class="current">Halaman {{ $daftarPengiriman->currentPage() }} dari {{ $daftarPengiriman->lastPage() }}</span>

                    @if ($daftarPengiriman->hasMorePages())
                        <a href="{{ $daftarPengiriman->nextPageUrl() }}">Berikutnya ›</a>
                    @else
                        <span class="disabled">Berikutnya ›</span>
                    @endif
                </div>
            @endif
        </div>
    @endif
@endsection