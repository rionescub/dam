<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\SiteTexts;
use App\Filament\Resources\Blogs\BlogResource;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Contests\ContestResource;
use App\Filament\Resources\Diplomas\DiplomaResource;
use App\Filament\Resources\Galleries\GalleryResource;
use App\Filament\Resources\Scores\ScoreResource;
use App\Filament\Resources\Sponsors\SponsorResource;
use App\Filament\Resources\Teams\TeamResource;
use App\Filament\Resources\Testimonials\TestimonialsResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Works\WorkResource;
use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\WorkDetails;
use App\Settings\SiteSettings;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * After the switch-over, links to Nova's pages (bookmarks, old emails,
 * notes) open the matching page of the new admin instead of a 404.
 */
class OldNovaLinks extends Controller
{
    /** Nova's resource URL key => the new admin's resource. */
    protected const RESOURCES = [
        'contests' => ContestResource::class,
        'works' => WorkResource::class,
        'work-details' => WorkResource::class,
        'scores' => ScoreResource::class,
        'diplomas' => DiplomaResource::class,
        'users' => UserResource::class,
        'teams' => TeamResource::class,
        'sponsors' => SponsorResource::class,
        'testimonials' => TestimonialsResource::class,
        'galleries' => GalleryResource::class,
        'contacts' => ContactResource::class,
        'blogs' => BlogResource::class,
    ];

    public function resource(Request $request, string $resource, ?string $id = null, ?string $action = null): RedirectResponse
    {
        if (! $request->user()) {
            return $this->signIn($request);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $class = self::RESOURCES[$resource] ?? null;
        $tenant = $this->tenant($request);

        if (! $class || ! $tenant) {
            return redirect()->to(Dashboard::getUrl(panel: 'admin', tenant: $tenant));
        }

        // Work Details are shown on their work
        if ($resource === 'work-details' && ctype_digit((string) $id)) {
            $id = (string) WorkDetails::query()->withoutGlobalScopes()->whereKey($id)->value('work_id');
        }

        $page = match (true) {
            $id === 'new' || $id === null && $action === 'new' => 'create',
            ctype_digit((string) $id) && $action === 'edit' => 'edit',
            ctype_digit((string) $id) => 'view',
            default => 'index',
        };

        if (! $class::hasPage($page)) {
            // One-page lists (Users, Scores…) edit in place: open the list
            $page = $class::hasPage('edit') && $page === 'view' ? 'edit' : 'index';
        }

        $parameters = in_array($page, ['view', 'edit'], true) ? ['record' => $id] : [];

        return redirect()->to($class::getUrl($page, $parameters, panel: 'admin', tenant: $tenant));
    }

    public function settings(Request $request, ?string $page = null): RedirectResponse
    {
        if (! $request->user()) {
            return $this->signIn($request);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $section = isset(SiteSettings::PAGES[$page]) ? $page : 'homepage';

        return redirect()->to(SiteTexts::getUrl(['section' => $section], panel: 'admin', tenant: $this->tenant($request)));
    }

    public function home(Request $request): RedirectResponse
    {
        if (! $request->user()) {
            return $this->signIn($request);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return redirect()->to(Dashboard::getUrl(panel: 'admin', tenant: $this->tenant($request)));
    }

    /** Sign in first, then come back to this link. */
    protected function signIn(Request $request): RedirectResponse
    {
        return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
    }

    /** The user's current country (signed-out users are sent to sign in by the admin itself). */
    protected function tenant(Request $request): ?Team
    {
        $user = $request->user();

        return $user?->currentTeam ?? ($user ? $user->getTenants(Filament::getPanel('admin'))->first() : null);
    }
}
