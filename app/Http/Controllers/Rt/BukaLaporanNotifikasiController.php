<?php

namespace App\Http\Controllers\Rt;

use App\Http\Controllers\Controller;
use App\Models\ReportNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BukaLaporanNotifikasiController extends Controller
{
    /**
     * PBI-43: buka detail laporan langsung dari notifikasi.
     * Notifikasi yang dibuka otomatis ditandai sudah dibaca (PBI-41 tetap bisa
     * membalikkannya), lalu Ketua RT diarahkan ke halaman detail laporan.
     */
    public function buka(Request $request, int $id): RedirectResponse
    {
        // Notifikasi milik RT lain atau yang tidak ada menghasilkan 404.
        $notification = ReportNotification::forUser($request->user())
            ->with('report:id,kode')
            ->findOrFail($id);

        if ($notification->report === null) {
            return redirect()
                ->route('rt.notifikasi.index')
                ->with('notifikasi_gagal', 'Laporan untuk notifikasi ini tidak ditemukan.');
        }

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return redirect()->route('rt.laporan.show', $notification->report->kode);
    }
}