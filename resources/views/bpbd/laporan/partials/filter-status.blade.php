{{-- PBI-15: pilihan filter status pada Laporan Masuk (BPBD). Dipakai di dalam form filter/urutan di index.blade.php. --}}
<div class="filter-status-field">
    <label for="filterStatus">Status</label>
    <select id="filterStatus" name="status" onchange="this.form.submit()">
        <option value="">Semua status</option>
        @foreach ($daftarStatus as $nilai => $label)
            <option value="{{ $nilai }}" @selected($statusDipilih === $nilai)>{{ $label }}</option>
        @endforeach
    </select>
</div>