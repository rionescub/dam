<?php

namespace App\Nova\Actions;

use App\Models\Contest;
use App\Scopes\CurrentTeam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;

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
        /** @var Contest $contest */
        $contest = $models->first();

        $name = self::nextYearName($contest);
        $startDate = $contest->start_date->copy()->addYear();

        // Only the team scope goes (the team is matched below); deleted
        // contests stay out, so deleting a wrong copy allows a new one
        $exists = Contest::withoutGlobalScope(CurrentTeam::class)
            ->where('team_id', $contest->team_id)
            ->where('name', $name)
            ->whereYear('start_date', $startDate->year)
            ->exists();

        if ($exists) {
            return Action::danger("\"{$name}\" already exists.");
        }

        $copy = DB::transaction(function () use ($contest, $name, $startDate) {
            $copy = $contest->replicate();
            $copy->name = $name;
            $copy->start_date = $startDate;
            $copy->end_date = $contest->end_date->copy()->addYear();
            $copy->jury_date = $contest->jury_date->copy()->addYear();
            $copy->ceremony_date = $contest->ceremony_date->copy()->addYear();
            $copy->user_id = auth()->id() ?? $contest->user_id;
            $copy->save();

            $copy->users()->sync($contest->users()->pluck('users.id'));
            $copy->sponsors()->sync($contest->sponsors()->pluck('sponsors.id'));

            return $copy;
        });

        return Action::visit("/resources/contests/{$copy->id}")
            ->withMessage("Created \"{$copy->name}\". Check its dates before it opens.");
    }

    /** The contest's name with its year moved on by one, or the new year appended. */
    public static function nextYearName(Contest $contest): string
    {
        $year = $contest->start_date->year;
        $next = $year + 1;

        $renamed = preg_replace('/\b'.$year.'\b/', (string) $next, $contest->name, -1, $count);

        return $count > 0 ? $renamed : trim($contest->name).' '.$next;
    }

    public function fields(NovaRequest $request)
    {
        return [];
    }
}
