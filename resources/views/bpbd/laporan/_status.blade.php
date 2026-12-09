{{-- PBI-33: sel status laporan + tombol untuk naik ke tahap berikutnya (Menunggu → Diverifikasi → Selesai) --}}
@php
    $statusLabels     = \App\Models\LaporanPaceklik::STATUS_LABELS;
    $statusClasses    = [1 => 'menunggu', 2 => 'diverifikasi', 3 => 'selesai'];
    $statusBerikutnya = $row->statusBerikutnya();
@endphp

<td id="status-{{ $row->id }}" data-status="{{ $row->status }}" data-assigned="{{ $isAssigned ? '1' : '0' }}">
    <span class="pill {{ $statusClasses[$row->status] ?? '' }}" data-status-pill>{{ $statusLabels[$row->status] ?? 'Tidak diketahui' }}</span>
    @if ($isAssigned)
        <span class="pill ditetapkan">Ditetapkan</span>
    @endif
    @if ($statusBerikutnya !== null)
        <button type="button" class="btn-sm" onclick="ubahStatusLaporan({{ $row->id }}, {{ $statusBerikutnya }}, this)">
            Lanjut ke {{ $statusLabels[$statusBerikutnya] }}
        </button>
    @endif
</td>

@once
    <script>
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

        // Menggambar ulang sel status sesuai status terbaru (tanpa reload halaman).
        function renderStatus(id, status) {
            const cell = document.getElementById('status-' + id);
            const assigned = cell.dataset.assigned === '1';
            const berikutnya = status < 3 ? status + 1 : null;

            let html = `<span class="pill ${STATUS_KELAS[status]}" data-status-pill>${STATUS_TEKS[status]}</span>`;

            if (assigned) {
                html += ' <span class="pill ditetapkan">Ditetapkan</span>';
            }

            if (berikutnya !== null) {
                html += ` <button type="button" class="btn-sm" onclick="ubahStatusLaporan(${id}, ${berikutnya}, this)">Lanjut ke ${STATUS_TEKS[berikutnya]}</button>`;
            }

            cell.dataset.status = status;
            cell.innerHTML = html;
        }
    </script>
@endonce