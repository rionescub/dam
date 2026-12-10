<?php

namespace App\Nova;

use App\Nova\Actions\DownloadWorksZip;
use App\Nova\Actions\ExportWorksToExcel;
use App\Nova\Filters\CallbackFilter;
use App\Nova\Filters\ContestFilter;
use App\Nova\Filters\ContestYearFilter;
use App\Nova\Filters\PossibleDuplicatesFilter;
use App\Nova\Filters\SentFromContestFilter;
use App\Nova\Filters\WorkDetailsFilter;
use App\Nova\Lenses\TopThree;
use App\Scopes\CurrentTeam;
use App\Scopes\WorkVisibleToTeam;
use App\Services\VideoLinks\VideoCheck;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\HasOne;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Image;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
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
        'title_en',
        'description',
        'description_en',
        'video_url',
        'file_path',
        // The participant and their details, so staff don't have to search Work Details or Users
        'details.full_name',
        'details.school',
        'details.mentor',
        'details.city',
        'details.county',
        'details.country',
        'details.phone',
        'user.email',
        'user.first_name',
        'user.last_name',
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
                ->hideFromIndex()
                ->sortable()
                ->rules('required', 'max:255'),

            Textarea::make('Description')
                ->rules('required'),

            Textarea::make('English Description', 'description_en')
                ->rules('required'),

            Text::make('Video URL')
                ->hideFromIndex()
                ->nullable(),

            // Set when the participant submits and by the daily works:check-videos
            Badge::make('Video', 'video_status')
                // No video (images) or not checked yet: a dash, never an error
                ->resolveUsing(fn ($status) => $status ?: 'none')
                ->map([
                    'none' => 'info',
                    'ok' => 'success',
                    'unverified' => 'warning',
                    'too_long' => 'danger',
                    'private' => 'danger',
                    'not_embeddable' => 'danger',
                    'not_found' => 'danger',
                    'folder' => 'danger',
                    'not_video' => 'danger',
                    'unsupported' => 'danger',
                ])
                ->labels([
                    'none' => '—',
                    'ok' => 'Plays',
                    'unverified' => 'Not verified',
                    'too_long' => 'Too long',
                    'private' => 'Private',
                    'not_embeddable' => 'Embedding off',
                    'not_found' => 'Not found',
                    'folder' => 'Folder link',
                    'not_video' => 'Not a video',
                    'unsupported' => 'Other site',
                ])
                ->withIcons()
                ->help('Whether the video plays on the site for everyone, checked on submission and every day during judging.')
                ->exceptOnForms(),

            Text::make('Video length', fn () => $this->video_duration === null ? null : VideoCheck::clock($this->video_duration))
                ->onlyOnDetail(),

            Text::make('Artwork Image', fn () => self::thumbnailHtml($this->resource))
                ->asHtml()
                ->onlyOnIndex(),

            ...$this->participantFields(),

            Image::make('Artwork Image', 'file_path')
                ->disk('public')
                ->thumbnail(function ($value, $disk) {
                    if (! $value || ! Storage::disk($disk)->exists($value)) {
                        return null;
                    }

                    return Storage::disk($disk)->url($value);
                })
                ->preview(function ($value, $disk) {
                    if (! $value || ! Storage::disk($disk)->exists($value)) {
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
                ->hideFromIndex()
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

                return ($contest->name ?? 'Unknown contest').' (work #'.$this->sourceWork->id.')';
            })
                ->exceptOnForms()
                // Only international copies have it: keep the column off national lists
                ->showOnIndex(fn () => self::listsInternationalCopies($request)),

            HasOne::make('Work Details', 'details', WorkDetails::class),

            HasMany::make('Scores'),
        ];
    }

    /**
     * The participant and their email on the works list, so staff don't switch
     * between Works, Work Details and Users. The detail page also shows the
     * whole Work Details record (HasOne below), where it is edited.
     *
     * @return array<int, Field>
     */
    protected function participantFields(): array
    {
        $detail = fn (string $column) => fn () => $this->details?->{$column};

        return [
            Text::make('Participant', $detail('full_name'))->exceptOnForms(),

            Text::make('Email', fn () => $this->user?->email
                ? '<a href="mailto:'.e($this->user->email).'" class="link-default">'.e($this->user->email).'</a>'
                : null)
                ->asHtml()
                ->exceptOnForms(),

            Text::make('Category', fn () => self::categoryLabel($this->details?->type))->exceptOnForms(),

            Text::make('Age Group', $detail('age_group'))->exceptOnForms(),

        ];
    }

    /** The EN team's lists (and superadmins') are where works sent from national contests show up. */
    protected static function listsInternationalCopies(NovaRequest $request): bool
    {
        $user = $request->user();

        return $user && ($user->is_super_admin() || $user->currentTeam?->link === 'en');
    }

    public static function categoryLabel(?string $type): ?string
    {
        return match ($type) {
            null, '' => null,
            'img' => 'Image',
            'video' => 'Video',
            'artwork' => 'Artwork',
            default => ucfirst($type),
        };
    }

    /** A small image for lists, or "—" when the work has no image. */
    public static function thumbnailHtml($work, int $size = 50): string
    {
        $path = $work?->thumbnail_path ?: $work?->file_path;

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return '—';
        }

        $url = Storage::disk('public')->url($path);

        return '<img src="'.e($url).'" alt="" loading="lazy" style="width:'.$size.'px;height:'.$size.'px;object-fit:cover;border-radius:6px;">';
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
            new ContestYearFilter,
            new ContestFilter,
            new WorkDetailsFilter('type', 'Category'),
            new WorkDetailsFilter('age_group', 'Age Group'),
            new WorkDetailsFilter('country', 'Country'),
            new CallbackFilter('Award', 'award', [
                '1st place (award rank 1)' => '1',
                '2nd place (award rank 2)' => '2',
                '3rd place (award rank 3)' => '3',
                'Any award (1–3)' => 'any',
                'Top 3 by score (rank 1–3)' => 'top3',
                'No award' => 'none',
            ], fn ($request, $query, $value) => match ($value) {
                'any' => $query->whereBetween('award_rank', [1, 3]),
                'top3' => $query->whereBetween('rank', [1, 3])->whereNotNull('total_score'),
                'none' => $query->where(fn ($q) => $q->whereNull('award_rank')->orWhere('award_rank', 0)),
                default => $query->where('award_rank', (int) $value),
            }),
            new CallbackFilter('Scoring', 'scoring', [
                'Not scored yet' => 'none',
                'Scored, not all finalized' => 'open',
                'All scores finalized' => 'finalized',
            ], fn ($request, $query, $value) => match ($value) {
                'none' => $query->whereDoesntHave('scores'),
                'open' => $query->whereHas('scores', fn ($q) => $q->where('is_finalized', false)),
                default => $query->whereHas('scores')->whereDoesntHave('scores', fn ($q) => $q->where('is_finalized', false)),
            }),
            new PossibleDuplicatesFilter,
            new SentFromContestFilter,
            new CallbackFilter('Video', 'video', [
                'Video problems (won\'t play or too long)' => 'problems',
                'Not verified' => 'unverified',
                'Plays' => 'ok',
            ], fn ($request, $query, $value) => match ($value) {
                'problems' => $query->whereNotNull('video_status')->whereNotIn('video_status', ['ok', 'unverified']),
                default => $query->where('video_status', $value),
            }),
        ];
    }

    /**
     * Get the lenses available for the resource.
     *
     * @return array
     */
    public function lenses(NovaRequest $request)
    {
        return [
            new TopThree,
        ];
    }

    /**
     * Get the actions available for the resource.
     *
     * @return array
     */
    public function actions(NovaRequest $request)
    {
        return [
            ExportWorksToExcel::make()->canSee(fn (NovaRequest $request) => $request->user()->is_organizer()),
            DownloadWorksZip::make()->canSee(fn (NovaRequest $request) => $request->user()->is_organizer()),
        ];
    }
}
