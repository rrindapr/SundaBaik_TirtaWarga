<?php

namespace App\Http\Controllers\Rt;

use App\Http\Controllers\Controller;
use App\Models\LaporanPaceklik;
use App\Models\ReportNotification;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $allReports = $user->laporan()
            ->orderByDesc('tanggal_lapor')
            ->orderByDesc('id')
            ->get();

        $sentThisMonth = $allReports
            ->filter(fn ($report) => $report->tanggal_lapor?->isSameMonth(now()))
            ->count();

        $completed = $allReports->where('status', LaporanPaceklik::STATUS_SELESAI)->count();

        $stats = [
            ['label' => 'Laporan dikirim',   'value' => $allReports->count(),              'note' => '+' . $sentThisMonth . ' laporan bulan ini'],
            ['label' => 'Sedang diproses',   'value' => $allReports->count() - $completed, 'note' => 'Menunggu tindak lanjut BPBD'],
            ['label' => 'Selesai ditangani', 'value' => $completed,                        'note' => 'Bantuan sudah disalurkan'],
        ];

        return view('rt.dashboard', [
            'stats'         => $stats,
            'latestReport'  => $allReports->first(),
            'reports'       => $allReports->take(5),
            'notifications' => ReportNotification::forUser($user)
                ->latest()
                ->orderByDesc('id')
                ->take(3)
                ->get(),
        ]);
    }
}