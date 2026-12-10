{{-- PBI-32: petugas BPBD menandai bantuan selesai disalurkan. Dipakai di bpbd/penetapan/show.blade.php. --}}

@if (session('penyelesaian_sukses'))
    <div class="alert ok" style="margin-top: 20px" role="status">
        <span>{{ session('penyelesaian_sukses') }}</span>
    </div>
@endif

@if (session('penyelesaian_gagal'))
    <div class="alert err" style="margin-top: 20px" role="alert">
        <span>{{ session('penyelesaian_gagal') }}</span>
    </div>
@endif

@if ($penetapan->status_bantuan === 'Dalam Pengiriman')
    <div class="verifikasi-bar" style="margin-top: 20px">
        <div class="verifikasi-bar-info">
            <span class="verifikasi-bar-ico">@include('partials.icon', ['name' => 'check'])</span>
            <div>
                <strong>Tandai Bantuan Selesai Disalurkan</strong>
                <p>
                    Tandai setelah air bersih sampai di wilayah <strong>{{ $laporan->alamat ?? '—' }}</strong>.
                    Laporan akan berstatus Selesai dan Ketua RT dapat melihat langkah "Bantuan selesai".
                </p>
            </div>
        </div>
        <form method="POST"
              action="{{ route('bpbd.penetapan.selesai', $penetapan) }}"
              onsubmit="return confirm('Tandai bantuan ini sudah selesai disalurkan? Status laporan menjadi Selesai.');"
              style="display: flex; flex-direction: column; gap: 10px; align-items: flex-start">
            @csrf
            <label style="display: flex; gap: 8px; align-items: center">
                <input type="checkbox" name="konfirmasi" value="1" required>
                Saya memastikan bantuan sudah tersalurkan di wilayah ini.
            </label>
            <button type="submit" class="btn-primary">
                @include('partials.icon', ['name' => 'check']) Tandai Selesai
            </button>
        </form>
    </div>
@elseif ($penetapan->status_bantuan === 'Selesai')
    <div class="verifikasi-bar sudah" style="margin-top: 20px">
        <div class="verifikasi-bar-info">
            <span class="verifikasi-bar-ico">@include('partials.icon', ['name' => 'check'])</span>
            <div>
                <strong>Bantuan wilayah ini sudah selesai disalurkan</strong>
                <p>Laporan {{ $laporan->kode ?? '—' }} berstatus Selesai.</p>
            </div>
        </div>
    </div>
@endif