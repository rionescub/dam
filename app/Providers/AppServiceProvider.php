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

        // The admin's country in the URL (/admin/{tenant}/...) is never one of
        // Nova's old paths, so /admin/resources/works reaches the redirect to
        // the new page (routes/web.php) instead of a country called "resources".
        // Set here, before the admin's routes are made.
        $this->app['router']->pattern('tenant', '(?!(?:resources|nova-settings|dashboards)(?:/|$))[^/]+');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
