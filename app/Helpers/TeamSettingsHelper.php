<?php

namespace App\Helpers;

use App\Settings\SiteSettings;
use Laravel\Nova\Fields\Date;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\File;
use Laravel\Nova\Fields\Image;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Fields\Trix;
use Laravel\Nova\Fields\URL;

class TeamSettingsHelper
{
    public const NOVA_FIELDS = [
        'text' => Text::class,
        'textarea' => Textarea::class,
        'trix' => Trix::class,
        'image' => Image::class,
        'file' => File::class,
        'url' => URL::class,
        'date' => Date::class,
        'number' => Number::class,
    ];

    public static function makeSetting($key, $name, $class): Field
    {
        return $class::make($name, $key);
    }

    /** Nova's fields of one site page, from the shared list (App\Settings\SiteSettings). */
    public static function novaFields(string $page): array
    {
        return array_map(
            fn (array $f) => self::makeSetting($f['key'], $f['label'], self::NOVA_FIELDS[$f['type']]),
            SiteSettings::fields($page)
        );
    }
}
