<?php

namespace App\View\Composers;

use App\Support\ReportNotificationSender;
use Illuminate\View\View;

class UnreadNotificationComposer
{
    public function compose(View $view): void
    {
        $user = auth()->user();

        $count = $user && $user->role === 'rt'
            ? ReportNotificationSender::unreadCountFor($user)
            : 0;

        $view->with('unreadNotificationCount', $count);
    }
}