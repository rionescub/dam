<?php

namespace App\Nova\Actions;

use App\Models\Work;
use App\Services\WorksZipExporter;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Downloads the selected works (or all matching the filters) as one ZIP:
 * their files plus works.csv. Built during the request: there is no queue
 * worker on the server.
 */
class DownloadWorksZip extends Action
{
    public $name = 'Download as ZIP';

    public $withoutConfirmation = true;

    /** "Select all matching" sends every work in one go, so they end up in one ZIP. */
    public static $chunkCount = 5000;

    public function handle(ActionFields $fields, Collection $models)
    {
        @set_time_limit(300);

        // Re-read through the team scope, so only works this user may see go in
        $works = Work::with(['details', 'contest', 'user'])
            ->whereKey($models->map->getKey()->all())
            ->orderBy('id')
            ->get();

        if ($works->isEmpty()) {
            return Action::danger('No works to download.');
        }

        $exporter = app(WorksZipExporter::class);
        $name = $exporter->build($works, auth()->user());

        return Action::download($exporter->downloadUrl($name, auth()->user()), $name);
    }

    public function fields(NovaRequest $request)
    {
        return [];
    }
}
