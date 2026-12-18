<?php

namespace App\Providers;

use App\Services\InternationalContestSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        // Logins from one address: a whole school class signs in from one
        // address, so this only stops password spraying across accounts. Wrong
        // passwords for one account are limited in UserApiController::login.
        RateLimiter::for('api-login', fn (Request $request) => Limit::perMinute(100)->by($request->ip()));

        // Reset emails: a few a minute per visitor, so no one floods mailboxes
        RateLimiter::for('password-email', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
    }
}
