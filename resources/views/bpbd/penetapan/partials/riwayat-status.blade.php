{{-- PBI-36: petugas BPBD menambah/mengubah catatan pada entri riwayat status. Dipakai di bpbd/penetapan/show.blade.php. --}}
<section class="section" id="riwayat-status-bpbd">
    <h2 class="section-title">Riwayat Status Laporan</h2>
    <p class="page-sub">Catatan yang Anda tulis di sini ditampilkan kepada Ketua RT pada riwayat status laporannya.</p>

    @if (session('catatan_sukses'))
        <div class="alert ok" style="margin-top: 14px" role="status">
            <span>{{ session('catatan_sukses') }}</span>
        </div>
    @endif

    @if (session('catatan_gagal'))
        <div class="alert err" style="margin-top: 14px" role="alert">
            <span>{{ session('catatan_gagal') }}</span>
        </div>
    @endif

    @if ($laporan && $laporan->logStatus->isNotEmpty())
        <ol class="detail-log card">
            @foreach ($laporan->logStatus as $log)
                @php
                    $bag     = 'catatan_' . $log->id;
                    $adaError = $errors->hasBag($bag);
                @endphp

                <li id="riwayat-{{ $log->id }}">
                    <span class="pill {{ $statusLaporanClasses[$log->status_baru] ?? '' }}">
                        {{ $statusLaporanLabels[$log->status_baru] ?? 'Tidak diketahui' }}
                    </span>

                    <div class="catatan-isi">
                        <strong>{{ $log->keterangan ?: 'Perubahan status' }}</strong>
                        <small class="mono">
                            {{ $log->created_at->format('d/m/Y H.i') }}
                            @if ($log->petugas)
                                · {{ $log->petugas }}
                            @endif
                        </small>

                        @if ($log->catatan)
                            <div class="catatan-box">
                                <span class="catatan-label">Catatan untuk Ketua RT</span>
                                <p>{!! nl2br(e($log->catatan)) !!}</p>
                                <small class="mono">
                                    {{ $log->catatan_oleh }}
                                    @if ($log->catatan_diubah_at)
                                        · {{ $log->catatan_diubah_at->format('d/m/Y H.i') }}
                                    @endif
                                </small>
                            </div>
                        @endif

                        <details class="catatan-edit" @if ($adaError) open @endif>
                            <summary class="link">{{ $log->catatan ? 'Ubah catatan' : 'Tambah catatan' }}</summary>

                            <form method="POST" action="{{ route('bpbd.riwayat.catatan.update', $log) }}">
                                @csrf
                                @method('PATCH')

                                <div class="field {{ $adaError ? 'invalid' : '' }}">
                                    <label for="catatan-{{ $log->id }}">Catatan</label>
                                    <textarea id="catatan-{{ $log->id }}"
                                              name="catatan"
                                              rows="3"
                                              maxlength="500"
                                              placeholder="Contoh: tim terkendala akses jalan, bantuan dijadwalkan ulang besok pagi.">{{ $adaError ? old('catatan') : $log->catatan }}</textarea>

                                    @if ($adaError)
                                        <div class="err">{{ $errors->getBag($bag)->first('catatan') }}</div>
                                    @endif

                                    <small class="catatan-hint">Maks. 500 karakter. Kosongkan lalu simpan untuk menghapus catatan.</small>
                                </div>

                                <button type="submit" class="btn-primary">Simpan Catatan</button>
                            </form>
                        </details>
                    </div>
                </li>
            @endforeach
        </ol>
    @else
        <p class="page-sub">Belum ada riwayat status.</p>
    @endif
</section>