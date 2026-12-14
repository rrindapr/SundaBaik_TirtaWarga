{{--
    PBI-24: Ubah atau batalkan penetapan bantuan oleh petugas BPBD.
    Dipisah ke partial agar perubahan di bpbd/penetapan/show.blade.php tetap minimal.
--}}
<link rel="stylesheet" href="{{ asset('css/bpbd-kelola-penetapan.css') }}">

@php
    $bisaDikelola = in_array($penetapan->status_bantuan, ['Aktif', 'Dalam Pengiriman'], true);
    $formatAngkaKelola = fn ($nilai) => number_format((int) $nilai, 0, ',', '.');
    $alokasiSekarang = (int) $penetapan->alokasi_tangki_liter;
    $opsiAlokasi = [
        5000  => '5.000 liter (1 tangki)',
        10000 => '10.000 liter (2 tangki)',
        15000 => '15.000 liter (3 tangki)',
    ];
    if (! array_key_exists($alokasiSekarang, $opsiAlokasi) && $alokasiSekarang >= 1000) {
        $opsiAlokasi[$alokasiSekarang] = $formatAngkaKelola($alokasiSekarang) . ' liter';
        ksort($opsiAlokasi);
    }
    $jadwalIso = \Illuminate\Support\Carbon::parse($penetapan->jadwal_distribusi)->format('Y-m-d');
    $minJadwal = date('Y-m-d');
@endphp

@if (session('kelola_sukses'))
    <div class="alert ok" style="margin-top: 16px" role="status">
        <span>{{ session('kelola_sukses') }}</span>
    </div>
@endif

@if (session('kelola_gagal'))
    <div class="alert err" style="margin-top: 16px" role="alert">
        <span>{{ session('kelola_gagal') }}</span>
    </div>
@endif

<div id="kelolaAlert" class="alert" style="display: none; margin-top: 16px" role="status">
    <span id="kelolaAlertMessage"></span>
    <button type="button" class="alert-close" onclick="tutupAlertKelola()" aria-label="Tutup">×</button>
</div>

@if ($bisaDikelola)
    <div class="kelola-bar">
        <div class="kelola-bar-text">
            <strong>Kelola Penetapan Bantuan</strong>
            <p>Perbaiki alokasi, jadwal, atau catatan jika terjadi kesalahan data/perubahan kondisi lapangan, atau batalkan penetapan ini.</p>
        </div>
        <div class="kelola-actions">
            <button type="button" class="btn-ghost" id="btnUbahPenetapan" onclick="bukaDialogUbahPenetapan()">
                Ubah Penetapan
            </button>
            <button type="button" class="btn-danger-outline" id="btnBatalPenetapan" onclick="bukaDialogBatalPenetapan()">
                Batalkan Penetapan
            </button>
        </div>
    </div>

    {{-- Dialog 1: Ubah data penetapan bantuan --}}
    <dialog id="ubahPenetapanDialog" class="dialog" aria-labelledby="ubahPenetapanTitle">
        <form id="ubahPenetapanForm" method="POST" action="{{ route('bpbd.penetapan.update', $penetapan) }}" onsubmit="kirimUbahPenetapan(event)">
            @csrf
            @method('PUT')

            <div class="dialog-head">
                <div>
                    <h2 id="ubahPenetapanTitle">Ubah penetapan bantuan</h2>
                    <p>Sesuaikan alokasi air, jadwal distribusi, atau catatan sesuai data dan kondisi lapangan terbaru.</p>
                </div>
                <button type="button" class="dialog-close" onclick="tutupDialogUbahPenetapan()" aria-label="Tutup">×</button>
            </div>

            <dl class="dialog-summary">
                <div>
                    <dt>No. Surat Tugas</dt>
                    <dd class="mono">{{ $penetapan->nomor_surat_tugas }}</dd>
                </div>
                <div>
                    <dt>Status Saat Ini</dt>
                    <dd>{{ $penetapan->status_bantuan }}</dd>
                </div>
                <div class="wide">
                    <dt>Wilayah</dt>
                    <dd>{{ $laporan->alamat ?? '—' }} · <span class="mono">{{ $laporan->kode ?? '—' }}</span></dd>
                </div>
            </dl>

            <div class="dialog-body">
                <div class="field-row">
                    <div class="field">
                        <label for="ubahAlokasi">Alokasi air</label>
                        <select id="ubahAlokasi" name="alokasi_tangki_liter" required>
                            @foreach ($opsiAlokasi as $nilai => $label)
                                <option value="{{ $nilai }}" @selected((int) old('alokasi_tangki_liter', $alokasiSekarang) === $nilai)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="ubahJadwal">Jadwal distribusi</label>
                        <input
                            type="date"
                            id="ubahJadwal"
                            name="jadwal_distribusi"
                            required
                            min="{{ $minJadwal }}"
                            value="{{ old('jadwal_distribusi', $jadwalIso >= $minJadwal ? $jadwalIso : $minJadwal) }}"
                        >
                    </div>
                </div>

                <div class="field">
                    <label for="ubahCatatan">Catatan verifikasi / lapangan <span class="optional">(opsional)</span></label>
                    <textarea id="ubahCatatan" name="catatan_verifikasi" rows="3" maxlength="1000" placeholder="Contoh: ditambah 1 tangki karena jumlah KK terdampak bertambah.">{{ old('catatan_verifikasi', $penetapan->catatan_verifikasi) }}</textarea>
                </div>
            </div>

            <div class="dialog-foot">
                <button type="button" class="btn-ghost" onclick="tutupDialogUbahPenetapan()">Batal</button>
                <button type="submit" class="btn-primary" id="ubahPenetapanSubmit">
                    @include('partials.icon', ['name' => 'check']) Simpan Perubahan
                </button>
            </div>
        </form>
    </dialog>

    {{-- Dialog 2: Konfirmasi batalkan penetapan bantuan --}}
    <dialog id="batalPenetapanDialog" class="dialog" aria-labelledby="batalPenetapanTitle">
        <form id="batalPenetapanForm" method="POST" action="{{ route('bpbd.penetapan.batal', $penetapan) }}" onsubmit="kirimBatalPenetapan(event)">
            @csrf

            <div class="dialog-head">
                <div>
                    <h2 id="batalPenetapanTitle">Batalkan penetapan bantuan</h2>
                    <p>Pastikan alasan pembatalan diisi dengan jelas untuk dokumentasi kondisi lapangan.</p>
                </div>
                <button type="button" class="dialog-close" onclick="tutupDialogBatalPenetapan()" aria-label="Tutup">×</button>
            </div>

            <div class="kelola-peringatan-batal">
                <strong>Perhatian sebelum membatalkan</strong>
                Status penetapan akan berubah menjadi <b>Dibatalkan</b> dan tidak dapat diubah atau diverifikasi lagi. Wilayah tetap dapat ditetapkan ulang dari menu <b>Laporan Masuk</b> jika masih membutuhkan bantuan.
            </div>

            <dl class="dialog-summary">
                <div>
                    <dt>No. Surat Tugas</dt>
                    <dd class="mono">{{ $penetapan->nomor_surat_tugas }}</dd>
                </div>
                <div>
                    <dt>ID Laporan</dt>
                    <dd class="mono">{{ $laporan->kode ?? '—' }}</dd>
                </div>
                <div class="wide">
                    <dt>Wilayah</dt>
                    <dd>{{ $laporan->alamat ?? '—' }} · <span class="mono">{{ $formatAngkaKelola($penetapan->alokasi_tangki_liter) }} liter</span></dd>
                </div>
            </dl>

            <div class="dialog-body">
                <div class="field">
                    <label for="alasanPembatalan">Alasan pembatalan</label>
                    <textarea
                        id="alasanPembatalan"
                        name="alasan_pembatalan"
                        rows="3"
                        minlength="5"
                        maxlength="500"
                        required
                        oninput="perbaruiTombolBatal()"
                        placeholder="Contoh: pasokan air PDAM sudah kembali normal atau terdapat kesalahan pemilihan wilayah."
                    ></textarea>
                </div>

                <label class="kelola-batal-check">
                    <input type="checkbox" id="batalPenetapanSetuju" name="konfirmasi_batal" value="1" onchange="perbaruiTombolBatal()">
                    <span>Saya yakin ingin membatalkan penetapan bantuan untuk wilayah terpilih di atas.</span>
                </label>
            </div>

            <div class="dialog-foot">
                <button type="button" class="btn-ghost" onclick="tutupDialogBatalPenetapan()">Kembali</button>
                <button type="submit" class="btn-danger" id="batalPenetapanSubmit" disabled>
                    Ya, batalkan penetapan
                </button>
            </div>
        </form>
    </dialog>

    <script>
        (function () {
            const dialogUbah = document.getElementById('ubahPenetapanDialog');
            const dialogBatal = document.getElementById('batalPenetapanDialog');
            const tombolSimpan = document.getElementById('ubahPenetapanSubmit');
            const inputAlasan = document.getElementById('alasanPembatalan');
            const cekBatal = document.getElementById('batalPenetapanSetuju');
            const tombolBatal = document.getElementById('batalPenetapanSubmit');

            function tampilkanAlertKelola(tipe, pesan) {
                const box = document.getElementById('kelolaAlert');
                box.className = 'alert ' + tipe;
                document.getElementById('kelolaAlertMessage').textContent = pesan;
                box.style.display = 'flex';
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }

            window.tutupAlertKelola = function () {
                document.getElementById('kelolaAlert').style.display = 'none';
            };

            window.bukaDialogUbahPenetapan = function () {
                dialogUbah.showModal();
            };

            window.tutupDialogUbahPenetapan = function () {
                dialogUbah.close();
            };

            window.bukaDialogBatalPenetapan = function () {
                inputAlasan.value = '';
                cekBatal.checked = false;
                perbaruiTombolBatal();
                dialogBatal.showModal();
            };

            window.tutupDialogBatalPenetapan = function () {
                dialogBatal.close();
            };

            window.perbaruiTombolBatal = function () {
                const alasanValid = inputAlasan.value.trim().length >= 5;
                tombolBatal.disabled = !(cekBatal.checked && alasanValid);
            };

            window.kirimUbahPenetapan = async function (event) {
                event.preventDefault();

                const form = document.getElementById('ubahPenetapanForm');
                if (!form.reportValidity()) return;

                tombolSimpan.disabled = true;

                try {
                    const response = await fetch("{{ route('bpbd.penetapan.update', $penetapan) }}", {
                        method: 'PUT',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        },
                        body: JSON.stringify({
                            alokasi_tangki_liter: parseInt(document.getElementById('ubahAlokasi').value, 10),
                            jadwal_distribusi: document.getElementById('ubahJadwal').value,
                            catatan_verifikasi: document.getElementById('ubahCatatan').value,
                        }),
                    });

                    const result = await response.json();

                    if (response.ok && result.success) {
                        dialogUbah.close();
                        tampilkanAlertKelola('ok', result.message || 'Perubahan penetapan berhasil disimpan.');
                        window.location.reload();
                    } else {
                        dialogUbah.close();
                        const firstError = result.errors ? Object.values(result.errors)[0][0] : null;
                        tampilkanAlertKelola('err', firstError || result.message || 'Gagal menyimpan perubahan penetapan.');
                    }
                } catch (error) {
                    dialogUbah.close();
                    tampilkanAlertKelola('err', 'Tidak dapat terhubung ke server. Coba lagi.');
                } finally {
                    tombolSimpan.disabled = false;
                }
            };

            window.kirimBatalPenetapan = async function (event) {
                event.preventDefault();

                if (!cekBatal.checked || inputAlasan.value.trim().length < 5) {
                    return;
                }

                tombolBatal.disabled = true;

                try {
                    const response = await fetch("{{ route('bpbd.penetapan.batal', $penetapan) }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        },
                        body: JSON.stringify({
                            alasan_pembatalan: inputAlasan.value.trim(),
                            konfirmasi_batal: true,
                        }),
                    });

                    const result = await response.json();

                    if (response.ok && result.success) {
                        dialogBatal.close();
                        tampilkanAlertKelola('ok', result.message || 'Penetapan bantuan berhasil dibatalkan.');
                        window.location.reload();
                    } else {
                        dialogBatal.close();
                        const firstError = result.errors ? Object.values(result.errors)[0][0] : null;
                        tampilkanAlertKelola('err', firstError || result.message || 'Gagal membatalkan penetapan.');
                        perbaruiTombolBatal();
                    }
                } catch (error) {
                    dialogBatal.close();
                    tampilkanAlertKelola('err', 'Tidak dapat terhubung ke server. Coba lagi.');
                    perbaruiTombolBatal();
                }
            };
        })();
    </script>
@endif