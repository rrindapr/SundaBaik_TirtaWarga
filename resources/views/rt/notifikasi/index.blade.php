@extends('layouts.app')

@section('title', 'Notifikasi')

@section('content')
    {{-- PBI-40, PBI-41, PBI-43 --}}
    <link rel="stylesheet" href="{{ asset('css/rt-notifikasi.css') }}">

    @php
        $statusLabels  = \App\Models\LaporanPaceklik::STATUS_LABELS;
        $statusClasses = [1 => 'menunggu', 2 => 'diverifikasi', 3 => 'selesai'];
    @endphp

    <div class="page-head">
        <div>
            <h1 class="page-title">Notifikasi</h1>
            <p class="page-sub">Pembaruan status laporan Anda dari BPBD, dikumpulkan di satu tempat.</p>
        </div>
        @if ($notifications->total() > 0)
            <span class="notif-summary {{ $unreadCount > 0 ? 'has-unread' : '' }}">
                {{ $unreadCount > 0 ? $unreadCount . ' belum dibaca' : 'Semua sudah dibaca' }}
            </span>
        @endif
    </div>

    {{-- PBI-41: konfirmasi setelah menandai notifikasi --}}
    @if (session('notifikasi_sukses'))
        <div class="alert ok" style="margin-top: 18px" role="status">
            <span>{{ session('notifikasi_sukses') }}</span>
        </div>
    @endif

    {{-- PBI-43: laporan dari notifikasi tidak ditemukan --}}
    @if (session('notifikasi_gagal'))
        <div class="alert err" style="margin-top: 18px" role="alert">
            <span>{{ session('notifikasi_gagal') }}</span>
        </div>
    @endif

    @if ($notifications->total() === 0)
        <div class="empty">
            <div class="ico">@include('partials.icon', ['name' => 'bell'])</div>
            <h2>Belum ada notifikasi</h2>
            <p>Saat BPBD memverifikasi atau menyelesaikan penanganan laporan Anda, pemberitahuannya akan muncul di sini.</p>
        </div>
    @else
        <ul class="card notif-page-list">
            @foreach ($notifications as $notification)
                @php $bukaUrl = route('rt.notifikasi.buka', $notification->id); @endphp
                <li class="notif-item {{ $notification->read_at ? '' : 'unread' }}">
                    <span class="notif-dot" aria-hidden="true"></span>
                    <div class="notif-body">
                        <div class="notif-top">
                            <strong class="notif-title">
                                {{-- PBI-43: judul membuka detail laporan --}}
                                <a href="{{ $bukaUrl }}" class="notif-title-link">{{ $notification->title }}</a>
                            </strong>
                            <span class="pill {{ $statusClasses[$notification->status] ?? '' }}">
                                {{ $statusLabels[$notification->status] ?? 'Tidak diketahui' }}
                            </span>
                            @unless ($notification->read_at)
                                <span class="notif-new">Baru</span>
                            @endunless
                        </div>
                        <p class="notif-message">{!! nl2br(e($notification->message)) !!}</p>
                        <div class="notif-meta">
                            @if ($notification->report)
                                <span class="mono">{{ $notification->report->kode }}</span>
                                <span aria-hidden="true">·</span>
                            @endif
                            <time class="mono" datetime="{{ $notification->created_at->toIso8601String() }}">
                                {{ $notification->created_at->format('d/m/Y H.i') }}
                            </time>
                            {{-- PBI-43: tautan eksplisit ke detail laporan --}}
                            <span aria-hidden="true">·</span>
                            <a href="{{ $bukaUrl }}" class="notif-detail-link">Lihat detail laporan ›</a>
                        </div>
                    </div>

                    {{-- PBI-41: tombol tandai sudah/belum dibaca --}}
                    <form method="POST"
                          action="{{ $notification->read_at
                                ? route('rt.notifikasi.belum-baca', $notification->id)
                                : route('rt.notifikasi.baca', $notification->id) }}"
                          class="notif-actions">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="page" value="{{ $notifications->currentPage() }}">
                        <button type="submit" class="btn-sm">
                            {{ $notification->read_at ? 'Tandai belum dibaca' : 'Tandai sudah dibaca' }}
                        </button>
                    </form>
                </li>
            @endforeach
        </ul>

        <div class="pager">
            <span>Menampilkan {{ $notifications->firstItem() }}–{{ $notifications->lastItem() }} dari {{ $notifications->total() }} notifikasi</span>
            @if ($notifications->hasPages())
                <div class="pager-links">
                    @if ($notifications->onFirstPage())
                        <span class="disabled">‹ Sebelumnya</span>
                    @else
                        <a href="{{ $notifications->previousPageUrl() }}">‹ Sebelumnya</a>
                    @endif

                    <span class="current">Halaman {{ $notifications->currentPage() }} dari {{ $notifications->lastPage() }}</span>

                    @if ($notifications->hasMorePages())
                        <a href="{{ $notifications->nextPageUrl() }}">Berikutnya ›</a>
                    @else
                        <span class="disabled">Berikutnya ›</span>
                    @endif
                </div>
            @endif
        </div>
    @endif
@endsection