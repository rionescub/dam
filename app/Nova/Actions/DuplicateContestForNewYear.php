<?php

namespace App\Nova\Actions;

use App\Models\Contest;
use App\Services\ContestDuplicator;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use RuntimeException;

/**
 * Creates next year's contest from this one, so a contest is never re-dated
 * for a new year (which mixed 2025 and 2026 works in SL contest 13).
 */
class DuplicateContestForNewYear extends Action
{
    public $name = 'Duplicate for new year';

    public $confirmText = 'Create next year\'s contest with the same settings, judges and sponsors, and all dates one year later?';

    public $confirmButtonText = 'Duplicate';

    public function handle(ActionFields $fields, Collection $models)
    {
        try {
            $copy = app(ContestDuplicator::class)->duplicate($models->first(), auth()->id());
        } catch (RuntimeException $e) {
            return Action::danger($e->getMessage());
        }

        return Action::visit("/resources/contests/{$copy->id}")
            ->withMessage("Created \"{$copy->name}\". Check its dates before it opens.");
    }

    public static function nextYearName(Contest $contest): string
    {
        return ContestDuplicator::nextYearName($contest);
    }

    public function fields(NovaRequest $request)
    {
        return [];
    }
}
