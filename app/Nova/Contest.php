<?php

namespace App\Nova;

use App\Models\Team;
use App\Nova\Actions\DuplicateContestForNewYear;
use App\Nova\Actions\RecalculateResults;
use App\Nova\Actions\SendToInternationalContest;
use App\Nova\Filters\CallbackFilter;
use App\Nova\Metrics\ContestUsers;
use App\Nova\Metrics\ContestWorks;
use App\Nova\Metrics\FinishingContests;
use App\Nova\Metrics\RunningContests;
use App\Nova\Metrics\UpcomingContests;
use App\Services\ContestResultsCalculator;
use App\Services\InternationalContestSender;
use Laravel\Nova\Actions\ExportAsCsv;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\BelongsToMany;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\MultiSelect;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Http\Requests\ActionRequest;
use Laravel\Nova\Http\Requests\NovaRequest;

class Contest extends Resource
{
    public static $model = \App\Models\Contest::class;

    public static $title = 'name';

    public static $search = ['id', 'name', 'phase'];

    public static function indexQuery(NovaRequest $request, $query)
    {
        if ($request->user()->is_super_admin()) {
            return $query;
        }

        return $query->where('team_id', $request->user()->current_team_id);
    }

    public function fields(NovaRequest $request)
    {
        return [
            ID::make()->sortable(),

            Text::make('Name')
                ->sortable()
                ->rules('required', 'max:255'),

            DateTime::make('Start Date')
                ->rules('required')
                // A contest with works can't be re-dated into another year
                ->updateRules(fn () => [function ($attribute, $value, $fail) {
                    if ($reason = $this->resource->yearChangeBlockedReason($value)) {
                        $fail($reason);
                    }
                }])
                ->sortable(),

            DateTime::make('End Date')
                ->rules('required', 'after:start_date')
                ->help('Submissions close at this time. Times are UTC, not local time (Romania is UTC+2, +3 in summer). 00:00 means the whole day.')
                ->sortable(),

            DateTime::make('Jury Date')
                ->rules('required', 'after:end_date')
                ->help('Judging opens at this time (UTC).')
                ->sortable(),

            DateTime::make('Ceremony Date')
                ->rules('required', 'after:jury_date')
                ->help('Judging closes at this time (UTC) and results are calculated within 15 minutes. 00:00 means the whole day (results just after midnight UTC).')
                ->sortable(),

            Number::make('Video length limit (seconds)', 'max_video_seconds')
                ->min(1)->max(3600)->step(1)
                ->nullable()
                ->hideFromIndex()
                ->help('Longest video a participant can submit. Empty = '.config('services.video.max_seconds', 60).' seconds.'),

            // MultiSelect::make('Type')
            //     ->options([
            //         'video' => 'Video',
            //         'photo' => 'Photo',
            //         'craft' => 'Craft',
            //     ]),

            Select::make('Phase')
                ->options([
                    'local' => 'Local',
                    'national' => 'National',
                    'international' => 'International',
                ])
                ->rules('required')
                ->sortable(),

            BelongsTo::make('Parent Contest', 'parentContest', self::class)
                ->nullable(),

            Textarea::make('Rules')
                ->rules('required'),

            Textarea::make('Description')
                ->rules('required'),

            BelongsTo::make('User', 'creator', User::class)
                ->rules('required')
                ->withMeta(['value' => auth()->id()]) // Setting default value to current user ID
                ->hideFromIndex(),

            HasMany::make('Users')
                ->hideFromIndex(),

            HasMany::make('Works'),

            Text::make('Works Submitted', function () {
                return $this->works()->count();
            })
                ->sortable()
                ->onlyOnIndex(),

            BelongsToMany::make('Sponsors'),

            Select::make('Team', 'team_id')
                ->options(function () {
                    return Team::all()->pluck('name', 'id');
                })
                ->rules('required')
                ->default(auth()->user()->current_team_id)
                ->displayUsing(function ($team) {
                    return Team::find($team)->name;
                })
                ->hideFromIndex(),
        ];
    }

    public function filters(NovaRequest $request)
    {
        return [
            new CallbackFilter('Year', 'contest_year', function () {
                return \App\Models\Contest::query()->whereNotNull('start_date')->pluck('start_date')
                    ->map(fn ($date) => (string) $date->year)->unique()->sortDesc()
                    ->mapWithKeys(fn ($year) => [$year => $year])->toArray();
            }, fn ($request, $query, $value) => $query->whereYear('start_date', $value)),
            new CallbackFilter('Phase', 'phase', ['Local' => 'local', 'National' => 'national', 'International' => 'international'],
                fn ($request, $query, $value) => $query->where('phase', $value)),
        ];
    }

    public function lenses(NovaRequest $request)
    {
        return [];
    }

    public function cards(NovaRequest $request)
    {
        return [
            new RunningContests,
            new FinishingContests,
            new UpcomingContests,
            (new ContestUsers)->onlyOnDetail(),
            (new ContestWorks)->onlyOnDetail(),
        ];
    }

    public function actions(NovaRequest $request)
    {
        return [
            ExportAsCsv::make()->withFormat(
                function ($model) {
                    return [
                        'id' => $model->id,
                        'name' => $model->name,
                        'start_date' => $model->start_date,
                        'end_date' => $model->end_date,
                        'phase' => $model->phase,
                        'type' => $model->type,
                        'parent_contest_id' => $model->parent_contest_id,
                        'rules' => $model->rules,
                        'description' => $model->description,
                        'user_id' => $model->user_id,
                    ];
                }
            ),
            RecalculateResults::make()
                ->sole()
                ->confirmText(RecalculateResults::confirmTextFor(
                    $this->resource->exists ? app(ContestResultsCalculator::class)->unfinalizedScoreCount($this->resource) : 0
                ))
                ->canSee(function (NovaRequest $request) {
                    // Running the action resolves it without a contest; canRun checks that one
                    if ($request instanceof ActionRequest) {
                        return $request->user()->is_admin();
                    }

                    return $request->user()->is_admin()
                        && $this->resource->exists
                        && app(ContestResultsCalculator::class)->canRecalculate($this->resource);
                })
                ->canRun(fn (NovaRequest $request, $contest) => $request->user()->is_admin()
                    && app(ContestResultsCalculator::class)->canRecalculate($contest)),
            DuplicateContestForNewYear::make()
                ->sole()
                ->canSee(fn (NovaRequest $request) => $request->user()->is_admin())
                ->canRun(fn (NovaRequest $request, $contest) => $request->user()->is_admin()),
            SendToInternationalContest::make()
                ->sole()
                ->canSee(function (NovaRequest $request) {
                    // Running the action resolves it without a contest; canRun checks that one
                    if ($request instanceof ActionRequest) {
                        return $request->user()->is_admin();
                    }

                    return $request->user()->is_admin()
                        && $this->resource->exists
                        && app(InternationalContestSender::class)->canSend($this->resource);
                })
                ->canRun(fn (NovaRequest $request, $contest) => $request->user()->is_admin()
                    && app(InternationalContestSender::class)->canSend($contest)),
        ];
    }
}
