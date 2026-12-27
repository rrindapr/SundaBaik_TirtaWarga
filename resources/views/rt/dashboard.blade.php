@extends('layouts.app')

@section('title', 'Ringkasan Ketua RT')

@section('content')
    @php
        $statusLabels  = \App\Models\LaporanPaceklik::STATUS_LABELS;
        $statusClasses = array_map('strtolower', $statusLabels);
    @endphp

    <div class="page-head">
        <div>
            <h1 class="page-title">Halo, {{ auth()->user()->name }}</h1>
            <p class="page-sub">Kirim laporan paceklik air dan pantau tindak lanjutnya dari BPBD.</p>
        </div>
        <a href="{{ route('rt.laporan.create') }}" class="btn-primary">@include('partials.icon', ['name' => 'plus']) Kirim Laporan</a>
    </div>

    @include('partials.laporan-flash')

    <nav class="tabs">
        <a href="{{ route('rt.dashboard') }}" class="active">Ringkasan</a>
        <a href="{{ route('rt.laporan.index') }}">Riwayat Laporan</a>
        <a href="{{ route('rt.notifikasi.index') }}">Notifikasi</a>
    </nav>

    <div class="kpi-row">
        @foreach ($stats as $stat)
            <div class="kpi">
                <div class="kpi-label">{{ $stat['label'] }}</div>
                <div class="kpi-value mono">{{ $stat['value'] }}</div>
                <div class="kpi-note">{{ $stat['note'] }}</div>
            </div>
        @endforeach
    </div>

    @if ($latestReport)
        @php
            $timeline = [
                ['title' => 'Laporan dikirim',   'time' => $latestReport->tanggal_lapor],
                ['title' => 'Diverifikasi BPBD', 'time' => $latestReport->diverifikasi_at],
                ['title' => 'Bantuan selesai',   'time' => $latestReport->selesai_at],
            ];
        @endphp

        <section class="section">
            <div class="section-head">
                <h2 class="section-title">Laporan Terakhir</h2>
                <span class="pill {{ $statusClasses[$latestReport->status] }}">{{ $statusLabels[$latestReport->status] }}</span>
            </div>
            <div class="card tracker">
                <div class="tracker-head">
                    <div>
                        <h3 class="mono"><a href="{{ route('rt.laporan.show', $latestReport->kode) }}">{{ $latestReport->kode }}</a></h3>
                        <p>{{ $latestReport->alamat }} · {{ $latestReport->jumlah_kk_terdampak }} KK terdampak</p>
                    </div>
                    <p>Dikirim {{ $latestReport->tanggal_lapor?->format('d/m/Y H:i') ?? '—' }}</p>
                </div>
                <div class="steps">
                    @foreach ($timeline as $index => $item)
                        @php
                            $stepNumber = $index + 1;
                            $stepClass = $stepNumber < $latestReport->status
                                ? 'done'
                                : ($stepNumber === $latestReport->status ? 'done current' : '');
                        @endphp
                        <div class="step {{ $stepClass }}">
                            <span class="node">@if ($stepNumber <= $latestReport->status)<svg viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg>@endif</span>
                            <strong>{{ $item['title'] }}</strong>
                            <small>{{ $item['time']?->format('d/m/Y H:i') ?? '—' }}</small>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <div class="split">
        <div>
            <div class="selects">
                <span class="select">Menampilkan: <strong>5 laporan terbaru</strong></span>
            </div>
            <div class="card table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>ID Laporan</th>
                            <th>Tanggal</th>
                            <th>Alamat</th>
                            <th>Terdampak</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($reports as $report)
                            <tr>
                                <td class="mono"><strong><a href="{{ route('rt.laporan.show', $report->kode) }}">{{ $report->kode }}</a></strong></td>
                                <td>{{ $report->tanggal_lapor?->format('d/m/Y') ?? '—' }}</td>
                                <td>{{ $report->alamat }}</td>
                                <td class="mono">{{ $report->jumlah_kk_terdampak }} KK</td>
                                <td><span class="pill {{ $statusClasses[$report->status] }}">{{ $statusLabels[$report->status] }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">Belum ada laporan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card" style="align-self:start;margin-top:52px">
            <div class="card-head">
                <h3>Notifikasi</h3>
                <a href="{{ route('rt.notifikasi.index') }}">Lihat semua</a>
            </div>
            <div class="notif-list">
                @forelse ($notifications as $notification)
                    <div class="notif {{ $notification->read_at ? '' : 'unread' }}">
                        <span class="dot"></span>
                        <div>
                            <strong>{{ $notification->title }}</strong>
                            <p>{{ $notification->message }}</p>
                            <small>{{ $notification->created_at->format('d/m/Y H:i') }}</small>
                        </div>
                    </div>
                @empty
                    <div class="notif">
                        <div><p>Belum ada notifikasi.</p></div>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
@endsection