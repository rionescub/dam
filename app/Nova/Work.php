<?php

namespace App\Nova;

use App\Nova\Resource;
use App\Nova\Filters\ContestFilter;
use App\Nova\Filters\ContestYearFilter;
use App\Nova\Filters\SentFromContestFilter;
use App\Scopes\CurrentTeam;
use App\Scopes\WorkVisibleToTeam;
use App\Nova\Filters\WorkDetailsFilter;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Actions\ExportAsCsv;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Image;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;

class Work extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\Work>
     */

    public static function indexQuery(NovaRequest $request, $query)
    {
        // The international copies' contest belongs to the EN team: load it anyway for its name
        $query->with([
            'contest' => fn ($query) => $query->withoutGlobalScope(CurrentTeam::class),
            'user',
            'details',
            'sourceWork.contest' => fn ($query) => $query->withoutGlobalScope(CurrentTeam::class),
        ]);

        return self::visibleTo($request, $query);
    }

    public static function detailQuery(NovaRequest $request, $query)
    {
        $query->with(['contest' => fn ($query) => $query->withoutGlobalScope(CurrentTeam::class), 'user', 'details']);

        return self::visibleTo($request, $query);
    }

    /** Same rule as the Work model's scope, for organizers too. */
    protected static function visibleTo(NovaRequest $request, $query)
    {
        $user = $request->user();

        return $user->is_super_admin() ? $query : WorkVisibleToTeam::constrain($query, $user);
    }


    public static $model = \App\Models\Work::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'name';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id',
        'name',
        'description',
        'title_en',
        'description_en',
        'video_url',
        'file_path',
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

            Text::make('Title', 'name')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make('English Title', 'title_en')
                ->sortable()
                ->rules('required', 'max:255'),

            Textarea::make('Description')
                ->rules('required'),

            Textarea::make('English Description', 'description_en')
                ->rules('required'),

            Text::make('Video URL')
                ->nullable(),

            Text::make('Artwork Image', function () {
                if (!$this->file_path || !Storage::disk('public')->exists($this->file_path)) {
                    return '—';
                }

                $url = Storage::disk('public')->url($this->file_path);

                return '<img src="' . e($url) . '" alt="Artwork" style="width:50px;height:50px;object-fit:cover;border-radius:6px;">';
            })->asHtml()->onlyOnIndex(),

            Image::make('Artwork Image', 'file_path')
                ->disk('public')
                ->thumbnail(function ($value, $disk) {
                    if (!$value || !Storage::disk($disk)->exists($value)) {
                        return null;
                    }

                    return Storage::disk($disk)->url($value);
                })
                ->preview(function ($value, $disk) {
                    if (!$value || !Storage::disk($disk)->exists($value)) {
                        return null;
                    }

                    return Storage::disk($disk)->url($value);
                })
                ->hideFromIndex(),

            Number::make('Rank')
                ->min(1)
                ->readonly()
                ->sortable()
                ->rules('required', 'integer', 'min:1'),

            Number::make('Award Rank')
                ->min(1)
                ->sortable()
                ->nullable(),

            Number::make('Total Score')
                ->sortable()
                ->readonly(),

            Boolean::make('View on Front')
                ->sortable()
                ->onlyOnForms(),

            BelongsTo::make('Contest')
                ->sortable()
                ->rules('required')
                // An international copy's contest is the EN team's: show its name, don't link to it
                ->viewable(! $request->user()
                    || $request->user()->is_super_admin()
                    || (int) optional($this->resource->contest)->team_id === (int) $request->user()->current_team_id),

            BelongsTo::make('User', 'user', User::class)
                ->sortable()
                ->rules('required')
                ->searchable()
                ->relatableQueryUsing(function (NovaRequest $request, $query) {
                    return $query->where('current_team_id', $request->user()->current_team_id);
                }),

            Text::make('Sent from', function () {
                if (! $this->sourceWork) {
                    return null;
                }

                // Without the team scope: the source contest is another team's. The index eager loads it.
                $contest = $this->sourceWork->relationLoaded('contest')
                    ? $this->sourceWork->contest
                    : $this->sourceWork->contest()->withoutGlobalScope(CurrentTeam::class)->first();

                return ($contest->name ?? 'Unknown contest') . ' (work #' . $this->sourceWork->id . ')';
            })->exceptOnForms(),

            HasMany::make('Scores'),
        ];
    }

    /**
     * Get the cards available for the request.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return array
     */
    public function cards(NovaRequest $request)
    {
        return [];
    }

    /**
     * Get the filters available for the resource.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return array
     */
    public function filters(NovaRequest $request)
    {
        return [
            new ContestYearFilter(),
            new ContestFilter(),
            new WorkDetailsFilter('type', 'Category'),
            new WorkDetailsFilter('age_group', 'Age Group'),
            new SentFromContestFilter(),
        ];
    }

    /**
     * Get the lenses available for the resource.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return array
     */
    public function lenses(NovaRequest $request)
    {
        return [];
    }

    /**
     * Get the actions available for the resource.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return array
     */
    public function actions(NovaRequest $request)
    {
        return [
            ExportAsCsv::make()
                ->withQuery(function ($query) {
                    $query->with(['user', 'contest', 'details']);

                    if (in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive($query->getModel()))) {
                        $query->withoutTrashed();
                    }

                    return $query;
                })
                ->withFormat(
                    function ($model) {
                        return [
                            'id' => $model->getKey(),
                            'title' => $model->name ?? '',
                            'name' => $model->details?->full_name ?? $model->user?->name ?? '',
                            'file_path' => $model->file_path ? asset('storage/' . $model->file_path) : ($model->video_url ?? ''),
                            'description' => $model->description ?? '',
                            'rank' => $model->rank ?? '',
                            'total_score' => $model->total_score ?? '',
                            'contest_name' => $model->contest?->name ?? '',
                            'user_name' => $model->user?->name ?? '',
                            'type' => $model->details?->type ?? '',
                            'age_group' => $model->details?->age_group ?? '',
                            'year' => $model->details?->year ?? '',
                            'country' => $model->details?->country ?? '',
                            'county' => $model->details?->county ?? '',
                            'city' => $model->details?->city ?? '',
                            'work_details_contact' => implode("\n", array_filter([
                                'Teacher name: ' . ($model->details?->mentor ?? '') . "\n",
                                'Email: ' . ($model->user->email ?? '') . "\n",
                                'Phone: ' . ($model->details?->phone ?? '') . "\n",
                                'School: ' . ($model->details?->school ?? '') . "\n",
                            ])),
                        ];
                    }
                ),
        ];
    }

}
