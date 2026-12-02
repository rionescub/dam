<?php

namespace App\Nova;

use App\Nova\Actions\ViewFrontEndAsUser;
use App\Nova\Filters\CallbackFilter;
use App\Services\Impersonation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Laravel\Nova\Actions\ExportAsCsv;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Password;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\ActionRequest;
use Laravel\Nova\Http\Requests\NovaRequest;

class User extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\User>
     */
    public static $model = \App\Models\User::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public function title()
    {
        return "{$this->first_name} {$this->last_name}";
    }

    /** The roles the current user may give; only superadmins may give "superadmin". */
    public static function roleOptions(NovaRequest $request): array
    {
        $roles = [
            'admin' => 'Admin',
            'organizer' => 'Organizer',
            'judge' => 'Judge',
            'teacher' => 'Teacher',
            'contestant' => 'Contestant',
            'user' => 'User',
        ];

        return $request->user()?->is_super_admin() ? ['superadmin' => 'Superadmin'] + $roles : $roles;
    }

    public static function indexQuery(NovaRequest $request, $query)
    {
        if ($request->user()->is_super_admin()) {
            return $query;
        }

        return $query->where('current_team_id', $request->user()->current_team_id);
    }

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id',
        'first_name',
        'last_name',
        'email',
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

            Text::make('First Name')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make('Last Name')
                ->sortable()
                ->rules('required', 'max:255'),

            Select::make('Role')
                ->options(self::roleOptions($request))
                ->displayUsingLabels()
                ->sortable()
                // Nova doesn't check a Select's value: without this, an admin could send "superadmin"
                ->rules('required', Rule::in(array_keys(self::roleOptions($request)))),

            Text::make('Email')
                ->sortable()
                ->rules('required', 'email', 'max:254')
                ->creationRules('unique:users,email')
                ->updateRules('unique:users,email,{{resourceId}}'),

            BelongsTo::make('Current Team', 'currentTeam', Team::class)
                ->nullable()
                ->displayUsing(fn ($team) => $team->name)
                ->hideFromIndex()
                ->relatableQueryUsing(function (NovaRequest $request, $query) {
                    if ($request->user()->is_super_admin()) {
                        return $query;
                    }

                    return $query->where('id', $request->user()->current_team_id);
                })
                ->fillUsing(function (NovaRequest $request, $model, $attribute, $requestAttribute) {
                    if (! $request->user()->is_super_admin()) {
                        $model->current_team_id = $request->user()->current_team_id;
                    } else {
                        $model->$attribute = $request->$requestAttribute;
                    }
                })
                ->default(fn (Request $request) => $request->user()->is_super_admin()
                    ? null
                    : $request->user()->current_team_id
                ),

            Password::make('Password')
                ->onlyOnForms()
                ->creationRules('required', Rules\Password::defaults())
                ->updateRules('nullable', Rules\Password::defaults()),

            Boolean::make('Further Communications')
                ->sortable(),

            Boolean::make('Verified', 'email_verified_at')
                ->resolveUsing(fn ($value) => ! is_null($value))
                ->exceptOnForms()
                ->sortable(),

            DateTime::make('Registered At', 'created_at')
                ->exceptOnForms()
                ->sortable(),

            DateTime::make('Email Verified At', 'email_verified_at')
                ->hideFromIndex()
                ->hideWhenUpdating()
                ->onlyOnForms()
                ->default(fn () => Carbon::now())
                ->fillUsing(function (NovaRequest $request, $model, $attribute) {
                    $model->{$attribute} = $request->exists($attribute)
                        ? $request->{$attribute}
                        : Carbon::now();
                })
                ->rules('required', 'date'),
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
            new CallbackFilter('Role', 'role', fn (NovaRequest $request) => array_flip(self::roleOptions($request)),
                fn ($request, $query, $value) => $query->where('role', $value)),
            new CallbackFilter('Verified', 'verified', ['Verified' => '1', 'Not verified' => '0'],
                fn ($request, $query, $value) => $value === '1' ? $query->whereNotNull('email_verified_at') : $query->whereNull('email_verified_at')),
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
        return [
            ExportAsCsv::make()->withFormat(function ($model) {
                return [
                    'id' => $model->id,
                    'first_name' => $model->first_name,
                    'last_name' => $model->last_name,
                    'email' => $model->email,
                    'role' => $model->role,
                    'date_of_birth' => $model->date_of_birth,
                    'registered_at' => $model->created_at,
                    'verified' => $model->email_verified_at ? 'yes' : 'no',
                ];
            }),
            ViewFrontEndAsUser::make()
                ->sole()
                ->canSee(function (NovaRequest $request) {
                    // Running the action resolves it without a user; canRun checks that one
                    if ($request instanceof ActionRequest) {
                        return $request->user()->is_admin();
                    }

                    return $this->resource->exists
                        && app(Impersonation::class)->canImpersonate($request->user(), $this->resource);
                })
                ->canRun(fn (NovaRequest $request, $user) => app(Impersonation::class)->canImpersonate($request->user(), $user)),
        ];
    }
}
