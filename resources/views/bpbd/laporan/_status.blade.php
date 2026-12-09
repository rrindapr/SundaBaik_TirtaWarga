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