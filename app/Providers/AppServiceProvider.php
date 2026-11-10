<?php

namespace App\Providers;

use App\Services\InternationalContestSender;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request, so the Contests list looks up the open EN contest once, not per row
        $this->app->scoped(InternationalContestSender::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
