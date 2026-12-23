<?php

namespace App\Http\Controllers\Bpbd;

use App\Http\Controllers\Controller;
use App\Models\LaporanPaceklik;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    private const AREA_COLORS = ['coral', 'blue', 'green', 'pink'];

    public function index()
    {
        $reports = LaporanPaceklik::with('user')->get();
        $weekStart = now()->startOfWeek(Carbon::MONDAY);
        $weeklyChart = $this->weeklyChart($reports, $weekStart);

        $highest = max(
            collect($weeklyChart)->max('received'),
            collect($weeklyChart)->max('completed')
        );

        return view('bpbd.dashboard', [
            'mainStats'     => $this->mainStats($reports, $weekStart),
            'statusStats'   => $this->statusStats($reports, $weekStart),
            'weeklyChart'   => $weeklyChart,
            'chartMax'      => max(5, (int) ceil($highest / 5) * 5),
            'areas'         => $this->areas($reports),
            'totalAffected' => $reports->sum('jumlah_kk_terdampak'),
        ]);
    }

    private function mainStats(Collection $reports, Carbon $weekStart): array
    {
        $newReports = $reports->where('tanggal_lapor', '>=', $weekStart);
        $verified = $reports->filter(fn ($report) => $report->tanggal_lapor && $report->diverifikasi_at);

        return [
            [
                'label' => 'Total laporan',
                'value' => $this->number($reports->count()),
                'note'  => '+' . $newReports->count() . ' minggu ini',
            ],
            [
                'label' => 'Warga terdampak',
                'value' => $this->number($reports->sum('jumlah_kk_terdampak')) . ' KK',
                'note'  => '+' . $this->number($newReports->sum('jumlah_kk_terdampak')) . ' KK minggu ini',
            ],
            [
                'label' => 'Rata-rata waktu tanggap',
                'value' => $this->averageResponse($verified),
                'note'  => 'dari ' . $verified->count() . ' laporan terverifikasi',
            ],
        ];
    }

    private function statusStats(Collection $reports, Carbon $weekStart): array
    {
        $dateColumns = [
            LaporanPaceklik::STATUS_MENUNGGU     => 'tanggal_lapor',
            LaporanPaceklik::STATUS_DIVERIFIKASI => 'diverifikasi_at',
            LaporanPaceklik::STATUS_SELESAI      => 'selesai_at',
        ];

        $stats = [];

        foreach (LaporanPaceklik::STATUS_LABELS as $status => $label) {
            $matching = $reports->where('status', $status);

            $stats[] = [
                'label' => $label,
                'value' => $this->number($matching->count()),
                'note'  => '+' . $matching->where($dateColumns[$status], '>=', $weekStart)->count() . ' minggu ini',
            ];
        }

        return $stats;
    }

    private function weeklyChart(Collection $reports, Carbon $weekStart): array
    {
        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $date = $weekStart->copy()->addDays($i);

            $days[] = [
                'day'       => $date->locale('id')->translatedFormat('D, j M'),
                'received'  => $reports->filter(fn ($report) => $report->tanggal_lapor?->isSameDay($date))->count(),
                'completed' => $reports->filter(fn ($report) => $report->selesai_at?->isSameDay($date))->count(),
            ];
        }

        return $days;
    }

    private function areas(Collection $reports): array
    {
        $total = $reports->sum('jumlah_kk_terdampak');

        return $reports
            ->groupBy('user_id')
            ->map(function (Collection $group) use ($total) {
                $affected = $group->sum('jumlah_kk_terdampak');

                return [
                    'name'     => Str::after($group->first()->user->name, 'Ketua RT '),
                    'reports'  => $group->count(),
                    'affected' => $affected,
                    'percent'  => $total > 0 ? round($affected / $total * 100) : 0,
                    'status'   => LaporanPaceklik::STATUS_LABELS[$group->min('status')],
                ];
            })
            ->sortByDesc('affected')
            ->take(count(self::AREA_COLORS))
            ->values()
            ->map(fn (array $area, int $index) => $area + ['color' => self::AREA_COLORS[$index]])
            ->all();
    }

    private function averageResponse(Collection $verified): string
    {
        if ($verified->isEmpty()) {
            return '—';
        }

        $minutes = (int) round($verified->avg(
            fn ($report) => $report->tanggal_lapor->diffInMinutes($report->diverifikasi_at)
        ));

        return intdiv($minutes, 60) . ' j ' . ($minutes % 60) . ' m';
    }

    private function number(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }
}