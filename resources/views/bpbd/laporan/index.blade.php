@extends('layouts.app')

@section('title', 'Laporan Masuk')

@section('content')
    {{-- PBI-14 --}}
    <link rel="stylesheet" href="{{ asset('css/bpbd-urutan-laporan.css') }}">
    {{-- PBI-15 --}}
    <link rel="stylesheet" href="{{ asset('css/bpbd-filter-status-laporan.css') }}">

    @php
        // Kolom status di database berupa angka (lihat migration laporan_paceklik).
        // "Ditetapkan" bukan status laporan: ditandai oleh adanya penetapan bantuan aktif (PBI-20).
        $statusLabels  = [1 => 'Menunggu', 2 => 'Diverifikasi', 3 => 'Selesai'];
        $statusClasses = [1 => 'menunggu', 2 => 'diverifikasi', 3 => 'selesai'];
        $severityClasses = ['Kritis' => 'kritis', 'Sedang' => 'sedang', 'Rendah' => 'rendah'];
    @endphp

    <div class="page-head">
        <div>
            <h1 class="page-title">Laporan Masuk</h1>
            <p class="page-sub">Laporan paceklik air dari seluruh Ketua RT. Pilih laporan untuk menetapkan wilayah penerima bantuan.</p>
        </div>
        <span class="count-badge">{{ count($daftarLaporan) }} laporan @if ($statusDipilih)· {{ $daftarStatus[$statusDipilih] }}@endif</span>
    </div>

    <div id="liveAlert" class="alert" style="display: none; margin-top: 24px" role="status">
        <span id="liveAlertMessage"></span>
        <button type="button" class="alert-close" onclick="hideAlert()" aria-label="Tutup">×</button>
    </div>

    {{-- PBI-15: kosong total (belum ada laporan sama sekali) dibedakan dari kosong karena filter --}}
    @if (! $adaLaporan)
        <div class="empty">
            <div class="ico">@include('partials.icon', ['name' => 'inbox'])</div>
            <h2>Belum ada laporan masuk</h2>
            <p>Laporan paceklik air yang dikirim Ketua RT akan muncul di sini.</p>
        </div>
    @else
        {{-- PBI-14: urutkan laporan berdasarkan jumlah KK terdampak --}}
        <form method="GET" action="{{ route('bpbd.laporan.index') }}" class="urutan-laporan">
            {{-- PBI-15: filter berdasarkan status laporan --}}
            @include('bpbd.laporan.partials.filter-status')
            <label for="urutan">Urutkan</label>
            <select id="urutan" name="urutan" onchange="this.form.submit()">
                <option value="">Bawaan (keparahan, terbaru)</option>
                @foreach ($daftarUrutan as $nilai => $label)
                    <option value="{{ $nilai }}" @selected($urutan === $nilai)>{{ $label }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="btn-sm">Terapkan</button></noscript>
            @if ($urutan || $statusDipilih)
                <a href="{{ route('bpbd.laporan.index') }}" class="link">Reset</a>
            @endif
        </form>

        {{-- PBI-15: tidak ada laporan yang cocok dengan filter --}}
        @if (count($daftarLaporan) === 0)
            <div class="empty">
                <div class="ico">@include('partials.icon', ['name' => 'inbox'])</div>
                <h2>Tidak ada laporan yang cocok</h2>
                <p>Tidak ada laporan berstatus {{ $statusDipilih ? $daftarStatus[$statusDipilih] : 'tersebut' }}. Pilih status lain, atau tekan Reset untuk melihat semua laporan.</p>
            </div>
        @else
        <div class="card table-wrap" style="margin-top: 16px">
            <table class="data">
                <thead>
                    <tr>
                        <th>ID Laporan</th>
                        <th>Pelapor</th>
                        <th>Alamat</th>
                        <th>Terdampak @if ($urutan === 'kk_terbanyak')<span class="urutan-panah" title="Terbanyak ke tersedikit">↓</span>@elseif ($urutan === 'kk_tersedikit')<span class="urutan-panah" title="Tersedikit ke terbanyak">↑</span>@endif</th>
                        <th>Keparahan</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftarLaporan as $row)
                        @php
                            $isAssigned = $row->penetapanAktif !== null;
                            $reporterName = $row->user->name ?? 'Tidak diketahui';
                        @endphp
                        <tr id="row-{{ $row->id }}"
                            data-id="{{ $row->id }}"
                            data-kode="{{ $row->kode }}"
                            data-reporter="{{ $reporterName }}"
                            data-address="{{ $row->alamat }}"
                            data-affected="{{ $row->jumlah_kk_terdampak }}"
                            data-assigned="{{ $isAssigned ? '1' : '0' }}">
                            <td class="mono"><strong>{{ $row->kode }}</strong></td>
                            <td>
                                <div class="cell-stack">
                                    {{ $reporterName }}
                                    {{-- PBI-11: tanggal lapor memakai kolom tanggal_lapor --}}
                                    <small class="mono">{{ $row->tanggal_lapor->format('d/m/Y H.i') }}</small>
                                </div>
                            </td>
                            <td class="cell-wrap">
                                {{ $row->alamat }}
                                @if ($row->keterangan)
                                    <small class="cell-note">{{ $row->keterangan }}</small>
                                @endif
                            </td>
                            <td class="mono">{{ $row->jumlah_kk_terdampak }} KK</td>
                            <td>
                                <span class="sev {{ $severityClasses[$row->tingkat_keparahan] ?? 'sedang' }}">
                                    {{ $row->tingkat_keparahan ?? 'Sedang' }}
                                </span>
                            </td>
                            @include('bpbd.laporan._status', ['row' => $row, 'isAssigned' => $isAssigned])
                            <td class="cell-action">
                                @if ((int) $row->status !== 1)
                                    <span class="btn-sm done">Sudah diproses</span>
                                @elseif (!$isAssigned)
                                    <button type="button" class="btn-sm" onclick="openAssignDialog({{ $row->id }})">
                                        @include('partials.icon', ['name' => 'flag']) Tetapkan
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    @endif

    {{-- PBI-20: dialog konfirmasi penetapan wilayah penerima bantuan --}}
    <dialog id="assignDialog" class="dialog" aria-labelledby="assignDialogTitle">
        <form id="assignForm" onsubmit="bukaKonfirmasiPenetapan(event)">
            <div class="dialog-head">
                <div>
                    <h2 id="assignDialogTitle">Tetapkan penerima bantuan</h2>
                    <p>Periksa data laporan, lalu tentukan alokasi dan jadwal distribusi air bersih.</p>
                </div>
                <button type="button" class="dialog-close" onclick="closeAssignDialog()" aria-label="Tutup">×</button>
            </div>

            <input type="hidden" id="dialogReportId" name="laporan_id">

            <dl class="dialog-summary">
                <div><dt>ID Laporan</dt><dd class="mono" id="dialogKode">—</dd></div>
                <div><dt>Pelapor</dt><dd id="dialogReporter">—</dd></div>
                <div class="wide"><dt>Alamat</dt><dd><span id="dialogAddress">—</span> · <span class="mono" id="dialogAffected">0</span> KK</dd></div>
            </dl>

            <div class="dialog-body">
                <div class="field">
                    <label for="officerName">Petugas verifikator</label>
                    <input type="text" id="officerName" value="{{ $petugasAktif }}" readonly>
                </div>

                <div class="field-row">
                    <div class="field">
                        <label for="waterAllocation">Alokasi air</label>
                        <select id="waterAllocation" name="alokasi_tangki_liter" required>
                            <option value="5000" selected>5.000 liter (1 tangki)</option>
                            <option value="10000">10.000 liter (2 tangki)</option>
                            <option value="15000">15.000 liter (3 tangki)</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="distributionDate">Jadwal distribusi</label>
                        <input type="date" id="distributionDate" name="jadwal_distribusi" required min="{{ date('Y-m-d') }}">
                    </div>
                </div>

                <div class="field">
                    <label for="verificationNote">Catatan verifikasi <span class="optional">(opsional)</span></label>
                    <textarea id="verificationNote" name="catatan_verifikasi" rows="3" maxlength="1000" placeholder="Contoh: akses jalan muat truk tangki, titik kumpul di balai RT."></textarea>
                </div>
            </div>

            <div class="dialog-foot">
                <button type="button" class="btn-ghost" onclick="closeAssignDialog()">Batal</button>
                <button type="submit" class="btn-primary" id="assignSubmit">@include('partials.icon', ['name' => 'check']) Lanjut ke konfirmasi</button>
            </div>
        </form>
    </dialog>
        {{-- PBI-21: dialog konfirmasi penetapan dan bukti penetapan --}}
    @include('bpbd.laporan.partials.konfirmasi-penetapan')
    <script>
        const assignDialog = document.getElementById('assignDialog');
        let selectedRow = null;

        // PBI-19: pilih laporan dari daftar, sorot barisnya, lalu buka dialog penetapan.
        function openAssignDialog(id) {
            clearSelection();

            const row = document.getElementById('row-' + id);
            if (!row) return;

            row.classList.add('row-selected');
            selectedRow = row;

            document.getElementById('dialogReportId').value = id;
            document.getElementById('dialogKode').textContent = row.dataset.kode;
            document.getElementById('dialogReporter').textContent = row.dataset.reporter;
            document.getElementById('dialogAddress').textContent = row.dataset.address;
            document.getElementById('dialogAffected').textContent = row.dataset.affected;

            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            document.getElementById('distributionDate').value = tomorrow.toISOString().split('T')[0];

            assignDialog.showModal();
        }

        function closeAssignDialog() {
            assignDialog.close();
        }

        function clearSelection() {
            if (selectedRow) {
                selectedRow.classList.remove('row-selected');
                selectedRow = null;
            }
        }

        assignDialog.addEventListener('close', clearSelection);

        // PBI-20: kirim penetapan ke server.
        async function submitAssignment(event) {
            event.preventDefault();

            const submitButton = document.getElementById('assignSubmit');
            const reportId = parseInt(document.getElementById('dialogReportId').value, 10);

            submitButton.disabled = true;

            try {
                const response = await fetch("{{ route('bpbd.penetapan.store') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    },
                    body: JSON.stringify({
                        laporan_id: reportId,
                        alokasi_tangki_liter: parseInt(document.getElementById('waterAllocation').value, 10),
                        jadwal_distribusi: document.getElementById('distributionDate').value,
                        catatan_verifikasi: document.getElementById('verificationNote').value,
                        konfirmasi: true, // PBI-21: hanya terkirim setelah petugas mengonfirmasi
                    }),
                });

                const result = await response.json();

                if (response.ok && result.success) {
                    showAlert('ok', result.message + ' Nomor surat tugas: ' + result.data.nomor_surat_tugas + '.');
                    markRowAssigned(reportId);
                    tampilkanBuktiPenetapan(result.data); // PBI-21
                    document.getElementById('assignForm').reset();
                } else {
                    const firstError = result.errors ? Object.values(result.errors)[0][0] : null;
                    showAlert('err', firstError || result.message || 'Penetapan gagal disimpan.');
                }
            } catch (error) {
                showAlert('err', 'Tidak dapat terhubung ke server. Coba lagi.');
            } finally {
                submitButton.disabled = false;
                closeAssignDialog();
            }
        }

        function markRowAssigned(id) {
            const row = document.getElementById('row-' + id);
            if (!row) return;

            row.dataset.assigned = '1';
            const cell = document.getElementById('status-' + id);
            cell.dataset.assigned = '1';
            renderStatus(id, parseInt(cell.dataset.status, 10));
            row.querySelector('.cell-action').innerHTML = '<span class="btn-sm done">Sudah ditetapkan</span>';
        }

        // PBI-33: label dan kelas status untuk menggambar ulang sel status tanpa reload.
        const STATUS_TEKS = {1: 'Menunggu', 2: 'Diverifikasi', 3: 'Selesai'};
        const STATUS_KELAS = {1: 'menunggu', 2: 'diverifikasi', 3: 'selesai'};

        // PBI-33: kirim permintaan perubahan status satu tingkat ke server.
        async function ubahStatusLaporan(id, statusBaru, button) {
            button.disabled = true;

            try {
                const response = await fetch(`{{ url('bpbd/laporan') }}/${id}/status`, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    },
                    body: JSON.stringify({ status_baru: statusBaru }),
                });

                const result = await response.json();

                if (response.ok && result.success) {
                    renderStatus(id, result.data.status);
                    showAlert('ok', result.message);
                } else {
                    const firstError = result.errors ? Object.values(result.errors)[0][0] : null;
                    showAlert('err', firstError || result.message || 'Status gagal diubah.');
                    button.disabled = false;
                }
            } catch (error) {
                showAlert('err', 'Tidak dapat terhubung ke server. Coba lagi.');
                button.disabled = false;
            }
        }

                function renderStatus(id, status) {
            const cell = document.getElementById('status-' + id);
            const assigned = cell.dataset.assigned === '1';

            let html = `<span class="pill ${STATUS_KELAS[status]}" data-status-pill>${STATUS_TEKS[status]}</span>`;

            if (assigned) {
                html += ' <span class="pill ditetapkan">Ditetapkan</span>';
            }

            // PBI-32: Selesai ditandai dari halaman penyaluran (bukan dari tabel).
            if (status === 2) {
                html += ` <a class="btn-sm" href="{{ route('bpbd.penetapan.index') }}">Tandai Selesai</a>`;
            }

            cell.dataset.status = status;
            cell.innerHTML = html;
        }

        function showAlert(type, message) {
            const alertBox = document.getElementById('liveAlert');
            alertBox.className = 'alert ' + type;
            document.getElementById('liveAlertMessage').textContent = message;
            alertBox.style.display = 'flex';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function hideAlert() {
            document.getElementById('liveAlert').style.display = 'none';
        }
    </script>
@endsection