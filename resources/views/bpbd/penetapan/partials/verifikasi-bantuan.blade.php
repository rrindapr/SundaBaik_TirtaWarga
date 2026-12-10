{{--
    PBI-25: Verifikasi bantuan pada wilayah terpilih melalui dialog konfirmasi.
    PBI-27: Pencatatan & dokumentasi waktu serta nama petugas verifikasi.
    Dipisah ke partial agar perubahan di bpbd/penetapan/show.blade.php tetap minimal.
--}}
<link rel="stylesheet" href="{{ asset('css/bpbd-verifikasi-bantuan.css') }}">

@php
    $formatAngka = fn ($nilai) => number_format((int) $nilai, 0, ',', '.');
    $bisaDiverifikasi = $penetapan->status_bantuan === 'Aktif';
    $waktuVerifikasiTercatat = $penetapan->diverifikasi_at?->format('d/m/Y H.i');
    $petugasVerifikasiTercatat = $penetapan->petugas_verifikasi;
@endphp

@if (session('verifikasi_sukses'))
    <div class="alert ok" style="margin-top: 20px" role="status">
        <span>{{ session('verifikasi_sukses') }}</span>
    </div>
@endif

@if (session('verifikasi_gagal'))
    <div class="alert err" style="margin-top: 20px" role="alert">
        <span>{{ session('verifikasi_gagal') }}</span>
    </div>
@endif

<div id="verifikasiAlert" class="alert" style="display: none; margin-top: 20px" role="status">
    <span id="verifikasiAlertMessage"></span>
    <button type="button" class="alert-close" onclick="tutupAlertVerifikasi()" aria-label="Tutup">×</button>
</div>

{{-- Panel status, tombol verifikasi (PBI-25), & dokumentasi petugas/waktu verifikasi (PBI-27) --}}
@if ($bisaDiverifikasi)
    <div id="verifikasiBar" class="verifikasi-bar">
        <div class="verifikasi-bar-info">
            <span class="verifikasi-bar-ico">@include('partials.icon', ['name' => 'check'])</span>
            <div>
                <strong>Verifikasi Bantuan Wilayah Terpilih</strong>
                <p>
                    Pastikan wilayah <strong>{{ $laporan->alamat ?? '—' }}</strong>
                    (<span class="mono">{{ $laporan->kode ?? '—' }}</span>)
                    sudah sesuai sebelum memverifikasi penyaluran bantuan.
                </p>
            </div>
        </div>
        <button type="button" class="btn-primary" id="btnBukaVerifikasi" onclick="bukaDialogVerifikasi()">
            @include('partials.icon', ['name' => 'check']) Verifikasi Bantuan
        </button>
    </div>
@elseif ($penetapan->status_bantuan === 'Dalam Pengiriman')
    <div class="verifikasi-bar sudah">
        <div class="verifikasi-bar-info">
            <span class="verifikasi-bar-ico">@include('partials.icon', ['name' => 'check'])</span>
            <div>
                <strong>Bantuan wilayah ini sudah diverifikasi</strong>
                <p>Penyaluran bantuan air bersih untuk wilayah {{ $laporan->alamat ?? '—' }} berstatus Dalam Pengiriman.</p>
                {{-- PBI-27: dokumentasi waktu dan petugas verifikasi --}}
                <dl class="verifikasi-audit">
                    <div>
                        <dt>Petugas Verifikasi</dt>
                        <dd>{{ $petugasVerifikasiTercatat ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt>Waktu Verifikasi</dt>
                        <dd class="mono">{{ $waktuVerifikasiTercatat ?? '—' }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>
@elseif ($penetapan->status_bantuan === 'Selesai')
    <div class="verifikasi-bar selesai">
        <div class="verifikasi-bar-info">
            <span class="verifikasi-bar-ico">@include('partials.icon', ['name' => 'check'])</span>
            <div>
                <strong>Penyaluran bantuan telah selesai</strong>
                <p>Bantuan air bersih untuk wilayah {{ $laporan->alamat ?? '—' }} sudah selesai disalurkan.</p>
                @if ($petugasVerifikasiTercatat || $waktuVerifikasiTercatat)
                    {{-- PBI-27: dokumentasi waktu dan petugas verifikasi tetap terjaga meski status sudah Selesai --}}
                    <dl class="verifikasi-audit">
                        <div>
                            <dt>Petugas Verifikasi</dt>
                            <dd>{{ $petugasVerifikasiTercatat ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt>Waktu Verifikasi</dt>
                            <dd class="mono">{{ $waktuVerifikasiTercatat ?? '—' }}</dd>
                        </div>
                    </dl>
                @endif
            </div>
        </div>
    </div>
@else
    <div class="verifikasi-bar batal">
        <div class="verifikasi-bar-info">
            <span class="verifikasi-bar-ico">@include('partials.icon', ['name' => 'flag'])</span>
            <div>
                <strong>Penetapan bantuan dibatalkan</strong>
                <p>Penetapan ini telah dibatalkan sehingga tidak dapat diverifikasi.</p>
            </div>
        </div>
    </div>
@endif

@if ($bisaDiverifikasi)
    {{-- Dialog 1: Konfirmasi verifikasi bantuan pada wilayah terpilih --}}
    <dialog id="verifikasiDialog" class="dialog" aria-labelledby="verifikasiDialogTitle">
        <form id="verifikasiForm" method="POST" action="{{ route('bpbd.penetapan.verifikasi', $penetapan) }}" onsubmit="kirimVerifikasiBantuan(event)">
            @csrf
            <input type="hidden" id="verifLaporanId" name="laporan_id" value="{{ $penetapan->laporan_id }}">

            <div class="dialog-head">
                <div>
                    <h2 id="verifikasiDialogTitle">Konfirmasi verifikasi bantuan</h2>
                    <p>Periksa kembali data wilayah terpilih di bawah ini. Nama petugas dan waktu verifikasi akan tercatat otomatis sebagai dokumentasi.</p>
                </div>
                <button type="button" class="dialog-close" onclick="tutupDialogVerifikasi()" aria-label="Tutup">×</button>
            </div>

            <div class="verifikasi-wilayah-box">
                <div class="verifikasi-wilayah-label">Wilayah Terpilih</div>
                <strong>{{ $laporan->alamat ?? '—' }}</strong>
                <small>
                    ID Laporan <span class="mono">{{ $laporan->kode ?? '—' }}</span>
                    · <span class="mono">{{ $formatAngka($laporan->jumlah_kk_terdampak ?? 0) }} KK</span> terdampak
                    · Pelapor: {{ $laporan?->user?->name ?? 'Tidak diketahui' }}
                </small>
            </div>

            <dl class="dialog-summary">
                <div>
                    <dt>No. Surat Tugas</dt>
                    <dd class="mono">{{ $penetapan->nomor_surat_tugas }}</dd>
                </div>
                <div>
                    <dt>Alokasi Air</dt>
                    <dd class="mono">{{ $formatAngka($penetapan->alokasi_tangki_liter) }} liter</dd>
                </div>
                <div>
                    <dt>Jadwal Distribusi</dt>
                    <dd class="mono">{{ $jadwal->format('d/m/Y') }}</dd>
                </div>
                <div>
                    <dt>Petugas Verifikasi</dt>
                    <dd>{{ auth()->user()->name }}</dd>
                </div>
                <div>
                    <dt>Status Bantuan Baru</dt>
                    <dd><span class="pill diverifikasi">Dalam Pengiriman</span></dd>
                </div>
                                <div>
                    <dt>Status Laporan Saat Ini</dt>
                    <dd>
                        <span class="pill menunggu">{{ \App\Models\LaporanPaceklik::STATUS_LABELS[(int) ($laporan?->status ?? 1)] ?? 'Menunggu' }}</span>
                        <small>(ditandai setelah pengecekan lapangan)</small>
                    </dd>
                </div>
            </dl>

            <div class="dialog-body">
                <div class="field">
                    <label for="verifCatatan">Catatan verifikasi <span class="optional">(opsional)</span></label>
                    <textarea id="verifCatatan" name="catatan_verifikasi" rows="3" maxlength="1000" placeholder="Contoh: lokasi sesuai titik laporan, armada tangki siap diberangkatkan.">{{ old('catatan_verifikasi', $penetapan->catatan_verifikasi) }}</textarea>
                </div>

                <label class="verifikasi-check">
                    <input type="checkbox" id="verifikasiSetuju" name="konfirmasi" value="1" onchange="perbaruiTombolVerifikasi()">
                    <span>Saya memastikan data wilayah terpilih di atas sudah benar dan siap memverifikasi penyaluran bantuan air bersih untuk wilayah ini.</span>
                </label>
            </div>

            <div class="dialog-foot">
                <button type="button" class="btn-ghost" onclick="tutupDialogVerifikasi()">Batal</button>
                <button type="submit" class="btn-primary" id="verifikasiSubmit" disabled>
                    @include('partials.icon', ['name' => 'check']) Ya, verifikasi bantuan
                </button>
            </div>
        </form>
    </dialog>

    {{-- Dialog 2: Bukti verifikasi berhasil (termasuk waktu & petugas verifikasi tercatat) --}}
    <dialog id="buktiVerifikasiDialog" class="dialog" aria-labelledby="buktiVerifikasiTitle">
        <div class="verifikasi-bukti-head">
            <span class="verifikasi-bukti-ico">@include('partials.icon', ['name' => 'check'])</span>
            <h2 id="buktiVerifikasiTitle">Bantuan berhasil diverifikasi</h2>
            <p>Waktu dan nama petugas verifikasi telah tercatat sebagai dokumentasi resmi.</p>
        </div>

        <dl class="dialog-summary">
            <div class="wide">
                <dt>No. Surat Tugas</dt>
                <dd class="mono verifikasi-bukti-nomor" id="buktiVerifNomor">—</dd>
            </div>
            <div>
                <dt>ID Laporan</dt>
                <dd class="mono" id="buktiVerifKode">—</dd>
            </div>
            <div>
                <dt>Waktu Verifikasi</dt>
                <dd class="mono" id="buktiVerifWaktu">—</dd>
            </div>
            <div class="wide">
                <dt>Wilayah Terpilih</dt>
                <dd><span id="buktiVerifAlamat">—</span> · <span class="mono" id="buktiVerifKK">0</span> KK</dd>
            </div>
            <div>
                <dt>Alokasi Air</dt>
                <dd class="mono" id="buktiVerifAlokasi">—</dd>
            </div>
            <div>
                <dt>Jadwal Distribusi</dt>
                <dd class="mono" id="buktiVerifJadwal">—</dd>
            </div>
            <div>
                <dt>Petugas Verifikasi</dt>
                <dd id="buktiVerifPetugas">—</dd>
            </div>
            <div>
                <dt>Status Bantuan</dt>
                <dd><span class="pill diverifikasi" id="buktiVerifStatus">Dalam Pengiriman</span></dd>
            </div>
        </dl>

        <div class="dialog-foot" style="margin-top: 20px">
            <a href="{{ route('bpbd.penetapan.index') }}" class="btn-ghost">Ke Daftar Penetapan</a>
            <button type="button" class="btn-primary" onclick="selesaiVerifikasi()">Tutup &amp; Perbarui Halaman</button>
        </div>
    </dialog>

    <script>
        (function () {
            const dialog = document.getElementById('verifikasiDialog');
            const buktiDialog = document.getElementById('buktiVerifikasiDialog');
            const setuju = document.getElementById('verifikasiSetuju');
            const tombolKirim = document.getElementById('verifikasiSubmit');
            let perluReload = false;

            function isiTeks(id, nilai) {
                const el = document.getElementById(id);
                if (el) {
                    el.textContent = (nilai === null || nilai === undefined || nilai === '') ? '—' : nilai;
                }
            }

            function tampilkanAlert(tipe, pesan) {
                const box = document.getElementById('verifikasiAlert');
                box.className = 'alert ' + tipe;
                document.getElementById('verifikasiAlertMessage').textContent = pesan;
                box.style.display = 'flex';
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }

            window.tutupAlertVerifikasi = function () {
                document.getElementById('verifikasiAlert').style.display = 'none';
            };

            window.bukaDialogVerifikasi = function () {
                setuju.checked = false;
                perbaruiTombolVerifikasi();
                dialog.showModal();
            };

            window.tutupDialogVerifikasi = function () {
                dialog.close();
            };

            window.perbaruiTombolVerifikasi = function () {
                tombolKirim.disabled = !setuju.checked;
            };

            window.kirimVerifikasiBantuan = async function (event) {
                event.preventDefault();

                if (!setuju.checked) {
                    return;
                }

                tombolKirim.disabled = true;

                try {
                    const response = await fetch("{{ route('bpbd.penetapan.verifikasi', $penetapan) }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        },
                        body: JSON.stringify({
                            laporan_id: parseInt(document.getElementById('verifLaporanId').value, 10),
                            konfirmasi: true,
                            catatan_verifikasi: document.getElementById('verifCatatan').value,
                        }),
                    });

                    const result = await response.json();

                    if (response.ok && result.success) {
                        dialog.close();
                        perluReload = true;

                        const data = result.data || {};
                        isiTeks('buktiVerifNomor', data.nomor_surat_tugas);
                        isiTeks('buktiVerifKode', data.kode_laporan);
                        isiTeks('buktiVerifWaktu', data.waktu_verifikasi);
                        isiTeks('buktiVerifAlamat', data.alamat);
                        isiTeks('buktiVerifKK', data.jumlah_kk_terdampak);
                        isiTeks('buktiVerifAlokasi', Number(data.alokasi_tangki_liter || 0).toLocaleString('id-ID') + ' liter');
                        isiTeks('buktiVerifJadwal', data.jadwal_distribusi);
                        isiTeks('buktiVerifPetugas', data.petugas_verifikasi || data.petugas_verifikator);
                        isiTeks('buktiVerifStatus', data.status_bantuan);

                        const btnBuka = document.getElementById('btnBukaVerifikasi');
                        if (btnBuka) {
                            btnBuka.disabled = true;
                        }

                        buktiDialog.showModal();
                    } else {
                        dialog.close();
                        const firstError = result.errors ? Object.values(result.errors)[0][0] : null;
                        tampilkanAlert('err', firstError || result.message || 'Verifikasi bantuan gagal disimpan.');
                        tombolKirim.disabled = !setuju.checked;
                    }
                } catch (error) {
                    dialog.close();
                    tampilkanAlert('err', 'Tidak dapat terhubung ke server. Coba lagi.');
                    tombolKirim.disabled = !setuju.checked;
                }
            };

            window.selesaiVerifikasi = function () {
                buktiDialog.close();
            };

            buktiDialog.addEventListener('close', function () {
                if (perluReload) {
                    window.location.reload();
                }
            });
        })();
    </script>
@endif