<?php

namespace App\Settings;

/**
 * The editable texts, pictures and files of the site's pages, per country
 * (stored in nova_settings by TeamSettingsRepository). One list for both
 * admins: app/Settings/Definitions/{Page}.php.
 */
class SiteSettings
{
    /** Page => what the site shows it for, in the admin's menu order. */
    public const PAGES = [
        'homepage' => 'Home page',
        'about' => 'About',
        'rules' => 'Rules',
        'results' => 'Results',
        'sponsors' => 'Sponsors page',
        'contact' => 'Contact',
        'privacy' => 'Privacy policy',
        'terms' => 'Terms and conditions',
        'translations' => 'Menus, buttons and messages',
        'emails' => 'Emails',
    ];

    /** @return list<array{key: string, label: string, type: string}> */
    public static function fields(string $page): array
    {
        $file = app_path('Settings/Definitions/'.ucfirst($page).'.php');

        if (! isset(self::PAGES[$page]) || ! is_file($file)) {
            return [];
        }

        return array_map(fn (array $f) => ['key' => $f[0], 'label' => $f[1], 'type' => $f[2]], require $file);
    }
}
