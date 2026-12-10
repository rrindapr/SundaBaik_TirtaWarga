{{-- PBI-31/32: status laporan berubah otomatis. Diverifikasi saat bantuan diverifikasi; Selesai saat penyaluran ditandai selesai. --}}
@php
    $statusLabels  = \App\Models\LaporanPaceklik::STATUS_LABELS;
    $statusClasses = [1 => 'menunggu', 2 => 'diverifikasi', 3 => 'selesai'];
@endphp

<td id="status-{{ $row->id }}" data-status="{{ $row->status }}" data-assigned="{{ $isAssigned ? '1' : '0' }}">
    <span class="pill {{ $statusClasses[$row->status] ?? '' }}" data-status-pill>{{ $statusLabels[$row->status] ?? 'Tidak diketahui' }}</span>
    @if ($isAssigned)
        <span class="pill ditetapkan">Ditetapkan</span>
    @endif
    @if ((int) $row->status === 2)
        <a class="btn-sm" href="{{ route('bpbd.penetapan.index') }}">Tandai Selesai</a>
    @endif
</td>