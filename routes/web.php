<?php

use App\Http\Controllers\DiplomaController;
use App\Models\Team;
use App\Services\WorksZipExporter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

// Redirect the root URL to the admin login page
Route::get('/', function () {
    return redirect('/admin/login');
});

// Rate limiter for login attempts
RateLimiter::for('login', function (Request $request) {
    return Limit::perMinute(5)->by($request->email.$request->ip());
});

Route::prefix('admin')->group(function () {

    Route::get('/login', fn () => view('auth.login'))->name('admin.login');

    Route::middleware(['auth'])->group(function () {
        Route::view('/dashboards/main', 'admin.dashboard')->name('admin.dashboard.main');

        Route::get('/diplomas/{diploma}', [DiplomaController::class, 'download'])
            ->name('diploma.download');

        // ZIPs and Excel files built by Nova's "Download as ZIP" / "Export to Excel"
        // (signed link, only for the admin who built it)
        Route::get('/works-zip/{file}', function (Request $request, string $file) {
            abort_unless((int) $request->query('user') === auth()->id(), 403);

            $path = WorksZipExporter::directory().'/'.basename($file);
            abort_unless(is_file($path), 404);

            return response()->download($path)->deleteFileAfterSend();
        })->middleware('signed')->where('file', 'works-[A-Za-z0-9-]+\.(zip|xlsx)')->name('works-zip.download');

        Route::get('/switch-team/{team}', function (Team $team) {
            abort_unless(auth()->user()?->is_super_admin(), 403);

            auth()->user()->forceFill(['current_team_id' => $team->id])->save();

            return redirect('/admin');
        })->name('admin.switch-team');
    });

    Route::fallback(function () {
        return redirect()->route('admin.login');
    });
});
