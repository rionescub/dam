<?php

return [

    /*
    | Which admin answers at /admin.
    |
    |   filament  The new admin at /admin. Nova is off (its gate refuses
    |             everyone, its pages move to /nova) and old Nova links
    |             under /admin redirect to the matching new page.
    |   nova      As before the switch-over: Nova at /admin, the new admin
    |             at /manage. The way back if something goes wrong: set
    |             ADMIN_PANEL=nova, then php artisan optimize:clear.
    |
    | Nova's code stays installed until a month after the switch-over
    | (PLAN-2027.md 2.7).
    */

    'panel' => env('ADMIN_PANEL', 'filament') === 'nova' ? 'nova' : 'filament',

];
