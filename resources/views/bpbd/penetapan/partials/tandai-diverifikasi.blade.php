{{-- PBI-31: pengecekan lapangan lalu penandaan laporan Diverifikasi oleh petugas BPBD. --}}
@php
    $statusLaporan = (int) ($laporan?->status);
    $bantuanDikirim = $penetapan->status_bantuan === 'Dalam Pengiriman';
@endphp

@if (session('diverifikasi_laporan_sukses'))
    <div class="alert ok" style="margin-top: 20px" role="status">
        <span>{{ session('diverifikasi_laporan_sukses') }}</span>
    </div>
@endif

@if (session('diverifikasi_laporan_gagal'))
    <div class="alert err" style="margin-top: 20px" role="alert">
        <span>{{ session('diverifikasi_laporan_gagal') }}</span>
    </div>
@endif

@if ($bantuanDikirim && $statusLaporan === \App\Models\LaporanPaceklik::STATUS_MENUNGGU)
    <form class="verifikasi-bar"
          method="POST"
          action="{{ route('bpbd.penetapan.diverifikasi-laporan', $penetapan) }}"
          style="margin-top: 20px; display: flex; flex-direction: column; gap: 14px; align-items: stretch">
        @csrf

        <div>
            <strong>Pengecekan Lapangan dan Penandaan Diverifikasi</strong>
            <p>
                Isi hasil pengecekan di lokasi <strong>{{ $laporan->alamat ?? '—' }}</strong>
                (<span class="mono">{{ $laporan->kode ?? '—' }}</span>).
                Laporan menjadi Diverifikasi setelah data ini disimpan.
            </p>
        </div>

        <label>
            Kondisi akses jalan
            <select name="kondisi_akses" required>
                <option value="">— Pilih —</option>
                @foreach (\App\Models\InspeksiLapangan::KONDISI_AKSES as $opsi)
                    <option value="{{ $opsi }}" @selected(old('kondisi_akses') === $opsi)>{{ $opsi }}</option>
                @endforeach
            </select>
        </label>

        <fieldset style="border: 0; padding: 0">
            <legend>Alamat sesuai dengan laporan?</legend>
            <label><input type="radio" name="alamat_sesuai" value="1" required @checked(old('alamat_sesuai') === '1')> Ya</label>
            <label><input type="radio" name="alamat_sesuai" value="0" @checked(old('alamat_sesuai') === '0')> Tidak</label>
        </fieldset>

        <fieldset style="border: 0; padding: 0">
            <legend>Jumlah KK sesuai dengan laporan ({{ $laporan->jumlah_kk_terdampak ?? 0 }} KK)?</legend>
            <label><input type="radio" name="jumlah_kk_sesuai" value="1" required @checked(old('jumlah_kk_sesuai') === '1')> Ya</label>
            <label><input type="radio" name="jumlah_kk_sesuai" value="0" @checked(old('jumlah_kk_sesuai') === '0')> Tidak</label>
        </fieldset>

        <label>
            Catatan pengecekan
            <textarea name="catatan" rows="3" minlength="10" maxlength="1000" required
                      placeholder="Contoh: akses jalan sempit, tangki dapat masuk, titik kumpul di balai RT.">{{ old('catatan') }}</textarea>
        </label>

        <label style="display: flex; gap: 8px; align-items: center">
            <input type="checkbox" name="konfirmasi" value="1" required>
            Saya memastikan hasil pengecekan ini benar.
        </label>

        <button type="submit" class="btn-primary">
            @include('partials.icon', ['name' => 'check']) Simpan dan Tandai Diverifikasi
        </button>
    </form>

@elseif ($bantuanDikirim && $statusLaporan === \App\Models\LaporanPaceklik::STATUS_DIVERIFIKASI && $laporan->inspeksi)
    <div class="verifikasi-bar sudah" style="margin-top: 20px">
        <div class="verifikasi-bar-info">
            <span class="verifikasi-bar-ico">@include('partials.icon', ['name' => 'check'])</span>
            <div>
                <strong>Pengecekan lapangan tercatat</strong>
                <dl class="verifikasi-audit">
                    <div>
                        <dt>Kondisi Akses</dt>
                        <dd>{{ $laporan->inspeksi->kondisi_akses }}</dd>
                    </div>
                    <div>
                        <dt>Alamat Sesuai</dt>
                        <dd>{{ $laporan->inspeksi->alamat_sesuai ? 'Ya' : 'Tidak' }}</dd>
                    </div>
                    <div>
                        <dt>Jumlah KK Sesuai</dt>
                        <dd>{{ $laporan->inspeksi->jumlah_kk_sesuai ? 'Ya' : 'Tidak' }}</dd>
                    </div>
                    <div>
                        <dt>Catatan</dt>
                        <dd>{{ $laporan->inspeksi->catatan }}</dd>
                    </div>
                    <div>
                        <dt>Petugas Pemeriksa</dt>
                        <dd>{{ $laporan->inspeksi->petugas }}</dd>
                    </div>
                    <div>
                        <dt>Waktu Pemeriksaan</dt>
                        <dd class="mono">{{ $laporan->inspeksi->diperiksa_at->format('d/m/Y H.i') }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>
@endif