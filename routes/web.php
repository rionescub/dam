<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Cache\RateLimiting\Limit;
use App\Http\Controllers\DiplomaController;
use Illuminate\Support\Facades\RateLimiter;
use App\Http\Controllers\CustomSettingsController;

// Redirect the root URL to the admin login page
Route::get('/', function () {
    return redirect('/admin/login');
});

// Rate limiter for login attempts
RateLimiter::for('login', function (Request $request) {
    return Limit::perMinute(5)->by($request->email . $request->ip());
});


Route::prefix('admin')->group(function () {

    Route::get('/login', fn() => view('auth.login'))->name('admin.login');

    Route::middleware(['auth'])->group(function () {
        Route::view('/dashboards/main', 'admin.dashboard')->name('admin.dashboard.main');

        Route::get('/diplomas/{diploma}', [DiplomaController::class, 'download'])
            ->name('diploma.download');

        // ZIPs built by Nova's "Download as ZIP" (signed link, only for the admin who built it)
        Route::get('/works-zip/{file}', function (Request $request, string $file) {
            abort_unless((int) $request->query('user') === auth()->id(), 403);

            $path = \App\Services\WorksZipExporter::directory().'/'.basename($file);
            abort_unless(is_file($path), 404);

            return response()->download($path)->deleteFileAfterSend();
        })->middleware('signed')->where('file', 'works-[A-Za-z0-9-]+\.zip')->name('works-zip.download');

        Route::get('/switch-team/{team}', function (\App\Models\Team $team) {
            abort_unless(auth()->user()?->is_super_admin(), 403);

            auth()->user()->forceFill(['current_team_id' => $team->id])->save();

            return redirect('/admin');
        })->name('admin.switch-team');
    });

    Route::fallback(function () {
        return redirect()->route('admin.login');
    });
});
