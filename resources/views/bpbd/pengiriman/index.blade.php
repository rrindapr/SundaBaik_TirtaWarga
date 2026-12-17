
@extends('layouts.app')

@section('title', 'Pengiriman Terverifikasi')

@section('content')

<div class="page-head">
    <div>
        <h1 class="page-title">Pengiriman Terverifikasi</h1>
        <p class="page-sub">
            Daftar pengiriman bantuan yang telah diverifikasi oleh petugas BPBD.
        </p>
    </div>
</div>

<div class="card" style="padding:20px; margin-bottom:20px;">

    <form method="GET"
          action="{{ route('bpbd.pengiriman.index') }}"
          style="display:flex; gap:10px;">

        <input
            type="search"
            name="cari"
            value="{{ $cari }}"
            placeholder="Cari nomor surat, kode laporan, wilayah, atau petugas..."
            style="flex:1; padding:12px; border:1px solid #ddd; border-radius:8px;"
        >

        <button type="submit"
                style="padding:10px 20px; border:0; border-radius:8px; background:#176b55; color:white; cursor:pointer;">
            Cari
        </button>

        @if($cari !== '')
            <a href="{{ route('bpbd.pengiriman.index') }}"
               style="padding:10px; text-decoration:none;">
                Reset
            </a>
        @endif

    </form>

</div>

<div class="card" style="padding:20px;">

    <h2 style="margin-bottom:20px;">
        Daftar Pengiriman
    </h2>

    @if($daftarPengiriman->isEmpty())

        <div style="padding:40px; text-align:center;">
            <h3>Belum Ada Pengiriman Terverifikasi</h3>
            <p style="color:#777;">
                Data pengiriman yang telah diverifikasi akan ditampilkan di sini.
            </p>
        </div>

    @else

        <div style="overflow-x:auto;">

            <table class="data" style="width:100%;">

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Nomor Surat Tugas</th>
                        <th>Kode Laporan</th>
                        <th>Wilayah</th>
                        <th>Jumlah KK</th>
                        <th>Alokasi Bantuan</th>
                        <th>Petugas Verifikasi</th>
                        <th>Tanggal Verifikasi</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    @foreach($daftarPengiriman as $index => $pengiriman)

                        <tr>
                            <td>
                                {{ $daftarPengiriman->firstItem() + $index }}
                            </td>

                            <td>
                                {{ $pengiriman->nomor_surat_tugas }}
                            </td>

                            <td>
                                {{ $pengiriman->laporan?->kode ?? '-' }}
                            </td>

                            <td>
                                {{ $pengiriman->laporan?->alamat ?? '-' }}
                            </td>

                            <td>
                                {{ number_format(
                                    $pengiriman->laporan?->jumlah_kk_terdampak ?? 0,
                                    0,
                                    ',',
                                    '.'
                                ) }} KK
                            </td>

                            <td>
                                {{ number_format(
                                    $pengiriman->alokasi_tangki_liter,
                                    0,
                                    ',',
                                    '.'
                                ) }} Liter
                            </td>

                            <td>
                                {{ $pengiriman->petugas_verifikasi ?? '-' }}
                            </td>

                            <td>
                                {{ $pengiriman->diverifikasi_at?->format('d/m/Y H:i') ?? '-' }}
                            </td>

                            <td>
                                <span>
                                    {{ $pengiriman->status_bantuan }}
                                </span>
                            </td>

                            <td>
                                <a href="{{ route(
                                    'bpbd.pengiriman.show',
                                    $pengiriman
                                ) }}"
                                style="color:#176b55; font-weight:600; text-decoration:none;">
                                    Detail
                                </a>
                            </td>
                        </tr>

                    @endforeach

                </tbody>

            </table>

        </div>

        <div style="margin-top:20px;">
            {{ $daftarPengiriman->links() }}
        </div>

    @endif

</div>

@endsection
