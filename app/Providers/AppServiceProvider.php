<?php

namespace App\Providers;

use App\Models\LogStatusLaporan;
use App\Observers\StatusChangeObserver;
use App\View\Composers\IncomingReportComposer;
use App\View\Composers\UnreadNotificationComposer;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        View::composer('layouts.app', IncomingReportComposer::class);

        LogStatusLaporan::observe(StatusChangeObserver::class);

        View::composer('layouts.app', UnreadNotificationComposer::class);
    }
}