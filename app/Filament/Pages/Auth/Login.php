<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Contracts\Support\Htmlable;

/** The site's sign-in look: Danube photo, white card, logo (styles in public/css/admin-theme.css). */
class Login extends BaseLogin
{
    public function getHeading(): string|Htmlable
    {
        return 'Admin sign in';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'For organizers and admins. Participants and judges sign in on the site.';
    }
}
