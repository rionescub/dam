<?php

namespace App\Nova\Actions;

use App\Models\Work;
use App\Services\WorksSpreadsheet;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * The selected works (or all matching the filters) as one Excel sheet: work,
 * participant, contact details, result and every judge's scores.
 */
class ExportWorksToExcel extends Action
{
    public $name = 'Export to Excel';

    public $withoutConfirmation = true;

    /** "Select all matching" sends every work in one go, so they end up in one file. */
    public static $chunkCount = 5000;

    public function handle(ActionFields $fields, Collection $models)
    {
        @set_time_limit(300);

        // Re-read through the team scope, so only works this user may see go in
        $works = Work::with(['details', 'contest', 'user'])
            ->whereKey($models->map->getKey()->all())
            ->get();

        if ($works->isEmpty()) {
            return Action::danger('No works to export.');
        }

        $spreadsheet = app(WorksSpreadsheet::class);
        $name = $spreadsheet->build($works, auth()->user());

        return Action::download($spreadsheet->downloadUrl($name, auth()->user()), $name);
    }

    public function fields(NovaRequest $request)
    {
        return [];
    }
}
