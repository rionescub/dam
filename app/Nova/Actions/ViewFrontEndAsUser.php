<?php

namespace App\Nova\Actions;

use App\Services\Impersonation;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Opens dam-fe in a new tab, logged in as this user, read-only.
 */
class ViewFrontEndAsUser extends Action
{
    public $name = 'View front end as this user';

    public $withoutConfirmation = true;

    public function handle(ActionFields $fields, Collection $models)
    {
        $impersonation = app(Impersonation::class);
        $admin = auth()->user();
        $target = $models->first();

        if (! $impersonation->canImpersonate($admin, $target)) {
            return Action::danger('You cannot view the front end as this user.');
        }

        $link = $target->currentTeam?->link ?? $admin->currentTeam?->link ?? 'en';
        $code = $impersonation->issueCode($admin, $target);

        return Action::openInNewTab(
            rtrim(config('app.frontend_url'), '/')."/{$link}/impersonate?code={$code}"
        );
    }

    public function fields(NovaRequest $request)
    {
        return [];
    }
}
