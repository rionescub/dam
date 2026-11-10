<?php

namespace App\Nova\Actions;

use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Downloads one diploma as PDF, through the admin route that builds it
 * (DiplomaController, limited to the admin's team by its route binding).
 *
 * It used to be queued (no worker runs, and Nova ignores a queued action's
 * download) and signed a route that doesn't exist, so it never worked.
 */
class GenerateDiplomaPDF extends Action
{
    public $name = 'Generate Diploma PDF';

    public $withoutConfirmation = true;

    public function handle(ActionFields $fields, Collection $models)
    {
        $diploma = $models->first();

        return Action::download(route('diploma.download', $diploma), "diploma_{$diploma->id}.pdf");
    }

    public function fields(NovaRequest $request)
    {
        return [];
    }
}
