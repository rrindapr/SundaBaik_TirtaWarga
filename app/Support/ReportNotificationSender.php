<?php

namespace App\Support;

use App\Models\LaporanPaceklik;
use App\Models\LogStatusLaporan;
use App\Models\ReportNotification;
use App\Models\User;

class ReportNotificationSender
{
    public static function send(LaporanPaceklik $report, LogStatusLaporan $log): ReportNotification
    {
        $content = ReportNotificationMessage::build($report, $log);

        return ReportNotification::firstOrCreate(
            ['status_log_id' => $log->id],
            [
                'user_id'    => $report->user_id,
                'laporan_id' => $report->id,
                'status'     => $log->status_baru,
                'title'      => $content['title'],
                'message'    => $content['message'],
            ]
        );
    }

    public static function unreadCountFor(User $user): int
    {
        return ReportNotification::forUser($user)->unread()->count();
    }
}