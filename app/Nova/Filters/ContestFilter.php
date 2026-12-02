<?php

namespace App\Nova\Filters;

use App\Models\Contest;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\NovaRequest;

class ContestFilter extends Filter
{
    public $component = 'select-filter';

    public $name = 'Contest';

    public function __construct(private bool $throughWork = false) {}

    public function apply(NovaRequest $request, $query, $value)
    {
        if ($this->throughWork) {
            return $query->whereHas('work', fn ($q) => $q->where('contest_id', $value));
        }

        return $query->where('contest_id', $value);
    }

    public function options(NovaRequest $request)
    {
        $user = $request->user();
        $query = Contest::withoutGlobalScopes()->orderBy('name');

        if (! $user->is_super_admin()) {
            $query->where('team_id', $user->current_team_id);
        }

        // Same-named contests of different years must stay separate options
        return $query->get()->mapWithKeys(fn ($c) => [self::label($c) => $c->id])->toArray();
    }

    /** The contest's name, with its year added when the name doesn't say it. */
    public static function label(Contest $contest): string
    {
        $year = $contest->start_date?->year;

        return $year && ! str_contains($contest->name, (string) $year)
            ? "{$contest->name} ({$year})"
            : $contest->name;
    }
}
