@extends('layouts.app')

@section('title', 'Rekap Pengiriman')

@section('content')
    {{-- PBI-30: style dipisah agar tidak mengubah tirtawarga.css --}}
    <link rel="stylesheet" href="{{ asset('css/bpbd-penetapan.css') }}">
    <link rel="stylesheet" href="{{ asset('css/bpbd-pengiriman.css') }}">

    @php
        $angka = fn ($nilai) => number_format((int) $nilai, 0, ',', '.');
        $persen = fn ($bagian, $total) => $total > 0 ? round($bagian / $total * 100) : 0;
        $maksPetugas = max(1, (int) $rekapPetugas->max('liter_total'));
        $maksWilayah = max(1, (int) $rekapWilayah->max('liter_total'));
    @endphp

    <a href="{{ route('bpbd.pengiriman.index') }}" class="back-link">‹ Kembali ke Pengiriman Terverifikasi</a>

    <div class="page-head">
        <div>
            <h1 class="page-title">Rekap Pengiriman</h1>
            <p class="page-sub">Total bantuan air bersih per petugas verifikasi dan per wilayah penerima.</p>
        </div>
    </div>

    {{-- Filter periode (tanggal verifikasi) --}}
    <form method="GET" action="{{ route('bpbd.pengiriman.rekap') }}" class="penetapan-search rekap-filter">
        <label>Diverifikasi dari
            <input type="date" name="dari" value="{{ $dari }}">
        </label>
        <label>sampai
            <input type="date" name="sampai" value="{{ $sampai }}">
        </label>
        <button type="submit" class="btn-sm">Terapkan</button>
        @if ($adaFilter)
            <a href="{{ route('bpbd.pengiriman.rekap') }}" class="link">Semua periode</a>
        @endif
    </form>

    {{-- Ringkasan --}}
    <div class="kpi-row">
        <div class="kpi">
            <div class="kpi-label">Air tersalurkan</div>
            <div class="kpi-value" data-testid="rekap-liter-tersalurkan">{{ $angka($ringkasan['liter_tersalurkan']) }} L</div>
            <div class="kpi-note">+ {{ $angka($ringkasan['liter_dikirim']) }} L masih dalam pengiriman</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">Pengiriman terverifikasi</div>
            <div class="kpi-value">{{ $angka($ringkasan['pengiriman']) }}</div>
            <div class="kpi-note">{{ $ringkasan['selesai'] }} selesai · {{ $ringkasan['dalam_pengiriman'] }} dalam pengiriman</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">Warga terlayani</div>
            <div class="kpi-value">{{ $angka($ringkasan['kk']) }} KK</div>
            <div class="kpi-note">di {{ $ringkasan['wilayah'] }} wilayah oleh {{ $ringkasan['petugas'] }} petugas</div>
        </div>
    </div>

    @if ($ringkasan['pengiriman'] === 0)
        <div class="empty">
            <div class="ico">@include('partials.icon', ['name' => 'check'])</div>
            @if ($adaFilter)
                <h2>Tidak ada pengiriman pada periode ini</h2>
                <p>Coba ubah rentang tanggal verifikasi.</p>
            @else
                <h2>Belum ada pengiriman terverifikasi</h2>
                <p>Rekap akan terisi setelah petugas memverifikasi bantuan dari halaman detail penetapan.</p>
            @endif
        </div>
    @else
        {{-- Rekap per petugas --}}
        <section class="section" id="rekap-petugas">
            <h2 class="section-title">Rekap per Petugas Verifikasi</h2>
            <div class="card table-wrap" style="margin-top: 18px">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Petugas</th>
                            <th>Pengiriman</th>
                            <th>Wilayah</th>
                            <th>Warga</th>
                            <th>Air Tersalurkan</th>
                            <th>Total Air</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rekapPetugas as $baris)
                            <tr>
                                <td>
                                    <div class="cell-stack">
                                        <strong>{{ $baris['petugas'] }}</strong>
                                        <small class="mono">Terakhir {{ $baris['terakhir']?->format('d/m/Y') ?? '—' }}</small>
                                    </div>
                                </td>
                                <td>
                                    <div class="cell-stack">
                                        <span class="mono">{{ $baris['pengiriman'] }}</span>
                                        <small>{{ $baris['selesai'] }} selesai · {{ $baris['dalam_pengiriman'] }} dikirim</small>
                                    </div>
                                </td>
                                <td class="mono">{{ $baris['wilayah'] }}</td>
                                <td class="mono">{{ $angka($baris['kk_terlayani']) }} KK</td>
                                <td class="mono">{{ $angka($baris['liter_tersalurkan']) }} L</td>
                                <td class="rekap-bar-cell">
                                    <span class="mono">{{ $angka($baris['liter_total']) }} L</span>
                                    <span class="rekap-bar" aria-hidden="true">
                                        <i class="selesai" style="width: {{ $persen($baris['liter_tersalurkan'], $maksPetugas) }}%"></i><i class="dikirim" style="width: {{ $persen($baris['liter_total'] - $baris['liter_tersalurkan'], $maksPetugas) }}%"></i>
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Rekap per wilayah --}}
        <section class="section" id="rekap-wilayah" style="border-bottom: 0">
            <h2 class="section-title">Rekap per Wilayah</h2>
            <div class="card table-wrap" style="margin-top: 18px">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Wilayah</th>
                            <th>Pengiriman</th>
                            <th>Warga</th>
                            <th>Petugas</th>
                            <th>Air Tersalurkan</th>
                            <th>Total Air</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rekapWilayah as $baris)
                            <tr>
                                <td class="cell-wrap">
                                    {{ $baris['alamat'] }}
                                    <small class="cell-note"><span class="mono">{{ $baris['kode'] }}</span> · {{ $baris['pelapor'] }}</small>
                                </td>
                                <td>
                                    <div class="cell-stack">
                                        <span class="mono">{{ $baris['pengiriman'] }}</span>
                                        <small>{{ $baris['selesai'] }} selesai · {{ $baris['dalam_pengiriman'] }} dikirim</small>
                                    </div>
                                </td>
                                <td class="mono">{{ $angka($baris['kk']) }} KK</td>
                                <td class="cell-wrap">{{ implode(', ', $baris['petugas']) }}</td>
                                <td class="mono">{{ $angka($baris['liter_tersalurkan']) }} L</td>
                                <td class="rekap-bar-cell">
                                    <span class="mono">{{ $angka($baris['liter_total']) }} L</span>
                                    <span class="rekap-bar" aria-hidden="true">
                                        <i class="selesai" style="width: {{ $persen($baris['liter_tersalurkan'], $maksWilayah) }}%"></i><i class="dikirim" style="width: {{ $persen($baris['liter_total'] - $baris['liter_tersalurkan'], $maksWilayah) }}%"></i>
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="rekap-legend">
                <span><i class="selesai"></i> Sudah tersalurkan (Selesai)</span>
                <span><i class="dikirim"></i> Masih dalam pengiriman</span>
            </div>
        </section>
    @endif
@endsection