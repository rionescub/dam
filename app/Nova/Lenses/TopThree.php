<?php

namespace App\Nova\Lenses;

use App\Models\Diploma;
use App\Models\WorkDetails;
use App\Nova\Contest;
use App\Nova\Filters\ContestFilter;
use App\Nova\Filters\ContestYearFilter;
use App\Nova\Work;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\LensRequest;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Lenses\Lens;

/**
 * The first three of every category and age group, per contest: ranks 1–3
 * from the scores (tied works included), in ranking order.
 */
class TopThree extends Lens
{
    public $name = 'Top 3 per category';

    public static function query(LensRequest $request, $query)
    {
        $detail = fn (string $column) => WorkDetails::query()
            ->withoutGlobalScopes()
            ->select($column)
            ->whereColumn('work_details.work_id', 'works.id')
            ->limit(1);

        $query->with(['details', 'user', 'contest'])
            ->whereBetween('works.rank', [1, 3])
            ->whereNotNull('works.total_score')
            // Ranked contests only: every work starts with rank 1 before ranking
            ->whereHas('contest', fn ($contest) => $contest->where(fn ($ranked) => $ranked
                ->whereNotNull('contests.results_calculated_at')
                ->orWhereIn('contests.id', Diploma::query()->withoutGlobalScopes()->select('contest_id'))))
            ->orderBy('works.contest_id')
            ->orderBy($detail('type'))
            // Youngest first: "6-11" + 0 is 6, before "12-18" (12) in MySQL and SQLite
            ->orderByRaw('('.$detail('age_group')->toSql().') + 0')
            ->orderBy('works.rank')
            ->orderByDesc('works.total_score');

        return $request->withFilters($query);
    }

    public function fields(NovaRequest $request)
    {
        return [
            ID::make()->hideFromIndex(),

            BelongsTo::make('Contest', 'contest', Contest::class),

            Text::make('Category', fn () => Work::categoryLabel($this->details?->type)),

            Text::make('Age Group', fn () => $this->details?->age_group),

            Number::make('Rank'),

            Number::make('Award Rank'),

            Number::make('Total Score'),

            Text::make('Image', fn () => Work::thumbnailHtml($this->resource))->asHtml(),

            Text::make('Title', 'name'),

            Text::make('Participant', fn () => $this->details?->full_name),

            Text::make('School', fn () => $this->details?->school),

            Text::make('Email', fn () => $this->user?->email),
        ];
    }

    public function filters(NovaRequest $request)
    {
        return [
            new ContestYearFilter,
            new ContestFilter,
        ];
    }

    public function actions(NovaRequest $request)
    {
        return [];
    }

    public function uriKey()
    {
        return 'top-three';
    }
}
