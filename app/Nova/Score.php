<?php

namespace App\Nova;

use App\Models\User;
use App\Nova\Filters\CallbackFilter;
use App\Nova\Filters\ContestFilter;
use App\Nova\Filters\ContestYearFilter;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\Date;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;

class Score extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\Score>
     */
    public static $model = \App\Models\Score::class;

    public static function indexQuery(NovaRequest $request, $query)
    {
        $user = $request->user();

        // If the user is not an admin, filter by the contests they have access to through the Work relationship
        if (! $user->is_admin()) {
            $query->whereHas('work.contest', function ($contestQuery) use ($user) {
                $contestQuery->where('team_id', $user->current_team_id);
            });
        }

        return $query;
    }

    /**
     * Modify the query used to retrieve a single resource for details.
     */
    public static function detailQuery(NovaRequest $request, $query)
    {
        $user = $request->user();

        // If the user is not an admin, filter by the contests they have access to through the Work relationship
        if (! $user->is_admin()) {
            $query->whereHas('work.contest', function ($contestQuery) use ($user) {
                $contestQuery->where('team_id', $user->current_team_id);
            });
        }

        return $query;
    }

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'id';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'user.first_name',
        'user.last_name',
        'user.email',
        'work.name',
        'id',
    ];

    /**
     * Get the fields displayed by the resource.
     *
     * @return array
     */
    public function fields(NovaRequest $request)
    {
        return [
            ID::make()->sortable(),

            BelongsTo::make('User')
                ->sortable()
                ->rules('required'),

            BelongsTo::make('Work')
                ->sortable()
                ->rules('required'),

            Number::make('Creativity Score')
                ->min(0)
                ->max(10)
                ->rules(
                    'required',
                    'integer',
                    'min:0',
                    'max:10'
                )
                ->sortable(),

            Number::make('Link Score')
                ->min(0)
                ->max(10)
                ->rules(
                    'required',
                    'integer',
                    'min:0',
                    'max:10'
                )
                ->sortable(),

            Number::make('Aesthetic Score')
                ->min(0)
                ->max(10)
                ->rules(
                    'required',
                    'integer',
                    'min:0',
                    'max:10'
                )
                ->sortable(),

            Number::make('Total Score')
                ->min(0)
                ->max(30)
                ->readonly()
                ->sortable(),

            Text::make('Contest', function () {
                return optional($this->work->contest)->name;
            })
                ->onlyOnIndex()
                ->sortable(),

            Text::make('Judge', function () {
                return trim(sprintf('%s %s', optional($this->user)->first_name ?? '', optional($this->user)->last_name ?? ''));
            })
                ->onlyOnIndex()
                ->sortable(),

            Boolean::make('Finalized', 'is_finalized')
                ->sortable(),

            Date::make('Date', 'created_at')
                ->onlyOnIndex()
                ->sortable(),

        ];
    }

    /**
     * Get the cards available for the request.
     *
     * @return array
     */
    public function cards(NovaRequest $request)
    {
        return [];
    }

    /**
     * Get the filters available for the resource.
     *
     * @return array
     */
    public function filters(NovaRequest $request)
    {
        return [
            new ContestYearFilter(throughWork: true),
            new ContestFilter(throughWork: true),
            new CallbackFilter('Judge', 'judge', function (NovaRequest $request) {
                // Judges who scored something the admin can see (Score's team scope)
                return User::whereIn('id', \App\Models\Score::query()->select('user_id'))
                    ->orderBy('first_name')->orderBy('last_name')
                    ->get()
                    ->mapWithKeys(fn ($judge) => [trim("{$judge->first_name} {$judge->last_name}")." ({$judge->email})" => $judge->id])
                    ->toArray();
            }, fn ($request, $query, $value) => $query->where('user_id', $value)),
            new CallbackFilter('Finalized', 'finalized', ['Finalized' => '1', 'Not finalized' => '0'],
                fn ($request, $query, $value) => $query->where('is_finalized', $value === '1')),
        ];
    }

    /**
     * Get the lenses available for the resource.
     *
     * @return array
     */
    public function lenses(NovaRequest $request)
    {
        return [];
    }

    /**
     * Get the actions available for the resource.
     *
     * @return array
     */
    public function actions(NovaRequest $request)
    {
        return [];
    }
}
