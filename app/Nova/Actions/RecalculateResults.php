<?php

namespace App\Nova\Actions;

use App\Services\ContestResultsCalculator;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Same as contest:update-results --contest=ID, for one contest from Nova.
 */
class RecalculateResults extends Action
{
    public $name = 'Recalculate results';

    public $confirmButtonText = 'Recalculate';

    public function handle(ActionFields $fields, Collection $models)
    {
        $calculator = app(ContestResultsCalculator::class);
        $contest = $models->first();

        if (! $calculator->canRecalculate($contest)) {
            return Action::danger('Results of this contest cannot be recalculated now.');
        }

        $count = $calculator->calculate($contest);

        return Action::message("Recalculated the ranks and diplomas of {$count} works.");
    }

    /** The confirmation text, warning about scores judges haven't finalized. */
    public static function confirmTextFor(int $unfinalized): string
    {
        $text = 'Sum the scores, rank every category and age group, and update the diplomas of this contest?';

        if ($unfinalized > 0) {
            $text .= " {$unfinalized} scores are not finalized yet and will be counted as they are.";
        }

        return $text;
    }

    public function fields(NovaRequest $request)
    {
        return [];
    }
}
