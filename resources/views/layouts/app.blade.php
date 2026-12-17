
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Dashboard') · TirtaWarga</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <link rel="stylesheet" href="{{ asset('css/tirtawarga.css') }}">
</head>

<body>

@php
    $user = auth()->user();
    $isBpbd = $user->role === 'bpbd';

    // Menu navigasi berdasarkan role pengguna
    $menu = $isBpbd
        ? [
            [
                'label' => 'Ringkasan',
                'route' => 'bpbd.dashboard',
                'icon' => 'grid',
            ],
            [
                'label' => 'Laporan Masuk',
                'route' => 'bpbd.laporan.index',
                'icon' => 'inbox',
                'badge' => $incomingReportCount ?? 0,
            ],
            [
                'label' => 'Peta Krisis',
                'route' => 'bpbd.peta.index',
                'icon' => 'map',
            ],
            [
                'label' => 'Penetapan Bantuan',
                'route' => 'bpbd.penetapan.index',
                'icon' => 'flag',
            ],
            [
                'label' => 'Verifikasi Pengiriman',
                'route' => 'bpbd.pengiriman.index',
                'icon' => 'check',
                'active' => ['bpbd.pengiriman.*'],
            ],
        ]
        : [
            [
                'label' => 'Ringkasan',
                'route' => 'rt.dashboard',
                'icon' => 'grid',
            ],
            [
                'label' => 'Kirim Laporan',
                'route' => 'rt.laporan.create',
                'icon' => 'send',
            ],
            [
                'label' => 'Riwayat Laporan',
                'route' => 'rt.laporan.index',
                'icon' => 'list',
                'active' => [
                    'rt.laporan.index',
                    'rt.laporan.show',
                ],
            ],
            [
                'label' => 'Notifikasi',
                'route' => 'rt.notifikasi.index',
                'icon' => 'bell',
                'badge' => $unreadNotificationCount ?? 0,
            ],
        ];

    // Membuat inisial nama pengguna
    $words = preg_split('/\s+/', trim($user->name));

    $initials = strtoupper(
        substr($words[0] ?? 'T', 0, 1) .
        substr($words[1] ?? '', 0, 1)
    );
@endphp

<div class="app">

    {{-- Sidebar --}}
    <aside class="sidebar">

        {{-- Brand --}}
        <div class="brand">
            <a href="{{ url('/') }}" class="brand-logo">
                @include('partials.logo')
                TirtaWarga
            </a>

            <a
                href="{{ $isBpbd ? '#' : route('rt.notifikasi.index') }}"
                class="brand-bell"
                aria-label="Notifikasi"
            >
                @include('partials.icon', ['name' => 'bell'])
                <span class="dot"></span>
            </a>
        </div>

        {{-- Role pengguna --}}
        <div class="role-badge">
            <span class="pulse"></span>
            Masuk sebagai
            <strong>{{ $isBpbd ? 'BPBD' : 'Ketua RT' }}</strong>
        </div>

        {{-- Navigasi --}}
        <nav class="nav">
            @foreach ($menu as $item)

                @php
                    $activeRoutes = $item['active'] ?? [$item['route']];
                    $isActive = request()->routeIs(...$activeRoutes);
                @endphp

                <a
                    href="{{ route($item['route']) }}"
                    class="{{ $isActive ? 'active' : '' }}"
                >
                    @include('partials.icon', [
                        'name' => $item['icon']
                    ])

                    {{ $item['label'] }}

                    @if (!empty($item['badge']))
                        <span class="count">
                            {{ $item['badge'] }}
                        </span>
                    @endif
                </a>

            @endforeach
        </nav>

        {{-- Bagian bawah sidebar --}}
        <div class="sidebar-foot">

            <a href="#" class="help">
                @include('partials.icon', ['name' => 'help'])
                Bantuan
            </a>

            {{-- Informasi pengguna --}}
            <div class="user-card">

                <div class="avatar {{ $isBpbd ? '' : 'rt' }}">
                    {{ $initials }}
                </div>

                <div class="user-meta">
                    <strong title="{{ $user->name }}">
                        {{ $user->name }}
                    </strong>

                    <span>
                        {{ $user->email }}
                    </span>
                </div>

                {{-- Tombol logout --}}
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <button
                        type="submit"
                        class="logout-btn"
                        title="Keluar"
                        aria-label="Keluar"
                    >
                        @include('partials.icon', [
                            'name' => 'logout'
                        ])
                    </button>
                </form>

            </div>
        </div>

    </aside>

    {{-- Konten utama --}}
    <main class="main">
        @yield('content')
    </main>

</div>

</body>
</html>
