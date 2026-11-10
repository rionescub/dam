<?php

namespace App\Nova\Filters;

use App\Models\Contest;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Limits a list to contests of one year (by start date), this year by default.
 * $throughWork is for resources linked to a contest through their work
 * (Work Details, Scores).
 */
class ContestYearFilter extends Filter
{
    public $component = 'select-filter';

    public $name = 'Contest Year';

    public function __construct(private bool $throughWork = false) {}

    public function apply(NovaRequest $request, $query, $value)
    {
        $relation = $this->throughWork ? 'work.contest' : 'contest';

        return $query->whereHas($relation, fn ($q) => $q->whereYear('start_date', $value));
    }

    public function options(NovaRequest $request)
    {
        $user = $request->user();
        $query = Contest::withoutGlobalScopes()->whereNotNull('start_date');

        if (! $user->is_super_admin()) {
            $query->where('team_id', $user->current_team_id);
        }

        return $query->pluck('start_date')
            ->map(fn ($date) => (string) $date->year)
            ->push((string) now()->year)
            ->unique()
            ->sortDesc()
            ->values()
            ->mapWithKeys(fn ($year) => [$year => $year])
            ->toArray();
    }

    public function default()
    {
        return (string) now()->year;
    }
}
