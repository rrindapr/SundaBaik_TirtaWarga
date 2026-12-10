<?php

namespace App\Observers;

use App\Models\LogStatusLaporan;
use App\Support\ReportNotificationSender;

class StatusChangeObserver
{
    public function created(LogStatusLaporan $log): void
    {
        if ($log->status_lama === null) {
            return;
        }

        if ($log->status_lama === $log->status_baru) {
            return;
        }

        $report = $log->laporan;

        if (! $report || ! $report->user_id) {
            return;
        }

        ReportNotificationSender::send($report, $log);
    }
}