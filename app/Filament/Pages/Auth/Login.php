<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The admin's sign-in. Same photo, logo, blue and font as the site, but a
 * different layout (photo panel + white panel, "Organizer area" badge) so
 * nobody takes it for the participants' sign-in. The panel and the badge
 * are added by AdminPanelProvider; styles in public/css/admin-theme.css.
 */
class Login extends BaseLogin
{
    public function getHeading(): string|Htmlable
    {
        return 'Sign in to the admin';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'With your organizer or admin account.';
    }

    /** The logo is on the photo panel. */
    public function hasLogo(): bool
    {
        return false;
    }
}
