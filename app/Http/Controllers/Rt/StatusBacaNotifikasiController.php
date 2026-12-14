<?php

namespace App\Http\Controllers\Rt;

use App\Http\Controllers\Controller;
use App\Models\ReportNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StatusBacaNotifikasiController extends Controller
{
    /**
     * PBI-41: tandai notifikasi sudah dibaca. Idempotent: jika sudah dibaca,
     * waktu baca pertama dipertahankan.
     */
    public function tandaiDibaca(Request $request, int $id): RedirectResponse
    {
        $notification = $this->cariMilikSendiri($request, $id);

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return $this->kembaliKeDaftar($request, 'Notifikasi ditandai sudah dibaca.');
    }

    /**
     * PBI-41: tandai notifikasi belum dibaca (mengosongkan read_at).
     */
    public function tandaiBelumDibaca(Request $request, int $id): RedirectResponse
    {
        $notification = $this->cariMilikSendiri($request, $id);

        if ($notification->read_at !== null) {
            $notification->update(['read_at' => null]);
        }

        return $this->kembaliKeDaftar($request, 'Notifikasi ditandai belum dibaca.');
    }

    // Notifikasi milik RT lain atau yang tidak ada akan menghasilkan 404.
    private function cariMilikSendiri(Request $request, int $id): ReportNotification
    {
        return ReportNotification::forUser($request->user())->findOrFail($id);
    }

    // Kembali ke halaman daftar yang sama (pagination dipertahankan).
    private function kembaliKeDaftar(Request $request, string $pesan): RedirectResponse
    {
        $halaman = max(1, (int) $request->input('page', 1));

        return redirect()
            ->route('rt.notifikasi.index', $halaman > 1 ? ['page' => $halaman] : [])
            ->with('notifikasi_sukses', $pesan);
    }
}