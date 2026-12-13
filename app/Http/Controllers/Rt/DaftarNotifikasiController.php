<?php

namespace App\Http\Controllers\Rt;

use App\Http\Controllers\Controller;
use App\Models\ReportNotification;
use App\Support\ReportNotificationSender;
use Illuminate\Http\Request;

class DaftarNotifikasiController extends Controller
{
    /**
     * PBI-40: daftar notifikasi milik Ketua RT yang sedang login.
     * Hanya notifikasi miliknya sendiri, terbaru di atas.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        $notifications = ReportNotification::forUser($user)
            ->with('report:id,kode,alamat')
            ->latest()
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('rt.notifikasi.index', [
            'notifications' => $notifications,
            'unreadCount'   => ReportNotificationSender::unreadCountFor($user),
        ]);
    }
}