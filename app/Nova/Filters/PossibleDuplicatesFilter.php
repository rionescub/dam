<?php

namespace App\Nova\Filters;

use Illuminate\Database\Query\Builder;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Works that look submitted twice: another (not deleted) work of the same
 * participant in the same contest, with the same title or with any title.
 */
class PossibleDuplicatesFilter extends Filter
{
    public $component = 'select-filter';

    public $name = 'Possible duplicates';

    public function apply(NovaRequest $request, $query, $value)
    {
        $works = $query->getModel()->getTable();

        return $query->whereExists(function (Builder $other) use ($works, $value) {
            $other->selectRaw('1')
                ->from("{$works} as other")
                ->whereColumn('other.user_id', "{$works}.user_id")
                ->whereColumn('other.contest_id', "{$works}.contest_id")
                ->whereColumn('other.id', '!=', "{$works}.id")
                ->whereNull('other.deleted_at');

            if ($value === 'title') {
                $other->whereRaw("LOWER(TRIM(other.name)) = LOWER(TRIM({$works}.name))");
            }
        })->orderBy("{$works}.user_id")->orderBy("{$works}.name")->orderBy("{$works}.id");
    }

    public function options(NovaRequest $request)
    {
        return [
            'Same participant, contest and title' => 'title',
            'Same participant and contest (any title)' => 'participant',
        ];
    }
}
