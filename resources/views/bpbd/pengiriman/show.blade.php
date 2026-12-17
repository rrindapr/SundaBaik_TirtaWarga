
@extends('layouts.app')

@section('title', 'Detail Pengiriman')

@section('content')

<a href="{{ route('bpbd.pengiriman.index') }}"
   style="display:inline-block; margin-bottom:20px; color:#176b55; text-decoration:none;">
    &larr; Kembali ke Daftar Pengiriman
</a>

<div class="page-head">
    <div>
        <h1 class="page-title">Detail Pengiriman</h1>
        <p class="page-sub">
            Informasi lengkap pengiriman bantuan yang sudah diverifikasi.
        </p>
    </div>
</div>

<div class="card" style="padding:24px;">

    <h2 style="margin-bottom:20px;">
        Informasi Pengiriman
    </h2>

    <table style="width:100%; border-collapse:collapse;">

        <tr>
            <td style="padding:12px; width:35%;">Nomor Surat Tugas</td>
            <td style="padding:12px;">
                <strong>{{ $penetapan->nomor_surat_tugas }}</strong>
            </td>
        </tr>

        <tr>
            <td style="padding:12px;">Status Pengiriman</td>
            <td style="padding:12px;">
                {{ $penetapan->status_bantuan }}
            </td>
        </tr>

        <tr>
            <td style="padding:12px;">Petugas Penetapan</td>
            <td style="padding:12px;">
                {{ $penetapan->petugas_bpbd }}
            </td>
        </tr>

        <tr>
            <td style="padding:12px;">Petugas Verifikasi</td>
            <td style="padding:12px;">
                {{ $penetapan->petugas_verifikasi ?? '-' }}
            </td>
        </tr>

        <tr>
            <td style="padding:12px;">Tanggal Verifikasi</td>
            <td style="padding:12px;">
                {{ $penetapan->diverifikasi_at?->format('d/m/Y H:i') ?? '-' }}
            </td>
        </tr>

        <tr>
            <td style="padding:12px;">Jadwal Distribusi</td>
            <td style="padding:12px;">
                {{ \Illuminate\Support\Carbon::parse(
                    $penetapan->jadwal_distribusi
                )->format('d/m/Y') }}
            </td>
        </tr>

    </table>

    <hr style="margin:25px 0; border:0; border-top:1px solid #eee;">

    <h2 style="margin-bottom:20px;">
        Informasi Wilayah Penerima
    </h2>

    <table style="width:100%; border-collapse:collapse;">

        <tr>
            <td style="padding:12px; width:35%;">Kode Laporan</td>
            <td style="padding:12px;">
                {{ $penetapan->laporan?->kode ?? '-' }}
            </td>
        </tr>

        <tr>
            <td style="padding:12px;">Nama Ketua RT</td>
            <td style="padding:12px;">
                {{ $penetapan->laporan?->user?->name ?? '-' }}
            </td>
        </tr>

        <tr>
            <td style="padding:12px;">Alamat Wilayah</td>
            <td style="padding:12px;">
                {{ $penetapan->laporan?->alamat ?? '-' }}
            </td>
        </tr>

        <tr>
            <td style="padding:12px;">Jumlah KK Terdampak</td>
            <td style="padding:12px;">
                {{ number_format(
                    $penetapan->laporan?->jumlah_kk_terdampak ?? 0,
                    0,
                    ',',
                    '.'
                ) }} KK
            </td>
        </tr>

        <tr>
            <td style="padding:12px;">Alokasi Bantuan Air</td>
            <td style="padding:12px;">
                {{ number_format(
                    $penetapan->alokasi_tangki_liter,
                    0,
                    ',',
                    '.'
                ) }} Liter
            </td>
        </tr>

        <tr>
            <td style="padding:12px;">Keterangan Laporan</td>
            <td style="padding:12px;">
                {{ $penetapan->laporan?->keterangan ?? '-' }}
            </td>
        </tr>

        <tr>
            <td style="padding:12px;">Catatan Verifikasi</td>
            <td style="padding:12px;">
                {{ $penetapan->catatan_verifikasi ?? '-' }}
            </td>
        </tr>

    </table>

</div>

@endsection
