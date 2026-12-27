@extends('layouts.app')

@section('title', 'Ringkasan BPBD')

@section('content')
    <div class="page-head">
        <div>
            <h1 class="page-title">Ringkasan</h1>
            <p class="page-sub">Pantau laporan paceklik air dan tentukan prioritas penyaluran bantuan.</p>
        </div>
    </div>

    <nav class="tabs">
        <a href="{{ route('bpbd.dashboard') }}" class="active">Ringkasan</a>
        <a href="{{ route('bpbd.laporan.index') }}">Laporan Masuk</a>
        <a href="{{ route('bpbd.peta.index') }}">Peta Krisis</a>
        <a href="{{ route('bpbd.penetapan.index') }}">Penetapan</a>
    </nav>

    <div class="kpi-row">
        @foreach ($mainStats as $stat)
            <div class="kpi">
                <div class="kpi-label">{{ $stat['label'] }}</div>
                <div class="kpi-value mono">{{ $stat['value'] }}</div>
                <div class="kpi-note">{{ $stat['note'] }}</div>
            </div>
        @endforeach
    </div>

    <div class="kpi-row flat">
        @foreach ($statusStats as $stat)
            <div class="kpi">
                <div class="kpi-label">Status: {{ $stat['label'] }}</div>
                <div class="kpi-value mono">{{ $stat['value'] }} <span style="font-size:18px;color:var(--muted);font-weight:600">laporan</span></div>
                <div class="kpi-note">{{ $stat['note'] }}</div>
            </div>
        @endforeach
    </div>

    <section class="section">
        <div class="section-head">
            <h2 class="section-title">Minggu Ini</h2>
            <div class="legend">
                <span><i style="background:var(--bar-1)"></i> Laporan masuk</span>
                <span><i style="background:var(--bar-2)"></i> Selesai ditangani</span>
            </div>
        </div>

        <div class="chart">
            <div class="chart-y">
                @for ($y = $chartMax; $y >= 0; $y -= $chartMax / 5)
                    <span>{{ $y }}</span>
                @endfor
            </div>
            <div class="chart-plot">
                <div class="chart-grid">
                    @for ($i = 0; $i < 6; $i++)
                        <div></div>
                    @endfor
                </div>
                <div class="chart-cols">
                    @foreach ($weeklyChart as $day)
                        <div class="chart-col">
                            <div class="bar b1" style="height: {{ $day['received'] / $chartMax * 100 }}%" data-v="{{ $day['received'] }} masuk"></div>
                            <div class="bar b2" style="height: {{ $day['completed'] / $chartMax * 100 }}%" data-v="{{ $day['completed'] }} selesai"></div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="chart-x">
                @foreach ($weeklyChart as $day)
                    <div>{{ $day['day'] }}<small>{{ $day['received'] }} laporan</small></div>
                @endforeach
            </div>
        </div>
    </section>

    @php
        $colors = ['coral' => 'var(--coral)', 'blue' => 'var(--blue)', 'green' => 'var(--green)', 'pink' => 'var(--pink)'];
        $start = 0;
        $slices = [];
        foreach ($areas as $area) {
            $end = $start + ($totalAffected > 0 ? $area['affected'] / $totalAffected * 100 : 0);
            $slices[] = $colors[$area['color']] . ' ' . $start . '% ' . $end . '%';
            $start = $end;
        }
        $slices[] = 'var(--line) ' . $start . '% 100%';
        $topArea = $areas[0] ?? null;
    @endphp

    <div class="split">
        <div>
            <div class="selects">
                <span class="select">Kelompokkan: <strong>Wilayah RT</strong></span>
                <span class="select">Urutkan: <strong>Terdampak terbanyak</strong></span>
            </div>
            <div class="card table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Wilayah</th>
                            <th>%</th>
                            <th>Terdampak</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($areas as $area)
                            <tr>
                                <td>
                                    <div class="cell-user">
                                        <span class="ring {{ $area['color'] }}">{{ $area['reports'] }}</span>
                                        <div>{{ $area['name'] }}<small>{{ $area['reports'] }} laporan</small></div>
                                    </div>
                                </td>
                                <td class="mono">{{ $area['percent'] }}%</td>
                                <td class="mono">{{ number_format($area['affected'], 0, ',', '.') }} KK</td>
                                <td><span class="pill {{ strtolower($area['status']) }}">{{ $area['status'] }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4">Belum ada laporan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card donut-card">
            @if ($topArea)
                <div class="donut-tip">
                    <div class="who"><span class="avatar">{{ strtoupper(substr($topArea['name'], 0, 2)) }}</span> {{ $topArea['name'] }}</div>
                    <div class="row"><span>Total terdampak</span><strong class="mono">{{ number_format($topArea['affected'], 0, ',', '.') }} KK</strong></div>
                </div>
            @endif
            <div class="donut-wrap">
                <div class="donut" style="background: conic-gradient({{ implode(', ', $slices) }});"></div>
                <div class="donut-legend">
                    @foreach ($areas as $area)
                        <span><i style="background: {{ $colors[$area['color']] }}"></i> {{ $area['name'] }} <b class="mono">{{ $area['percent'] }}%</b></span>
                    @endforeach
                    <span style="margin-top:6px;color:var(--muted)">Total <b class="mono" style="color:var(--ink)">{{ number_format($totalAffected, 0, ',', '.') }} KK</b></span>
                </div>
            </div>
        </div>
    </div>
@endsection