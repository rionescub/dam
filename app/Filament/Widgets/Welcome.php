<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\SiteTexts;
use App\Filament\Resources\Contests\ContestResource;
use App\Filament\Resources\Works\WorkResource;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;

/** The home page's banner: the Danube, a greeting and the most used links. */
class Welcome extends Widget
{
    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    // Shown with the page, not after it
    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.welcome';

    /** @return list<array{label: string, url: string, icon: string, external?: bool}> */
    public function links(): array
    {
        $links = [
            ['label' => 'Contests', 'url' => ContestResource::getUrl('index'), 'icon' => 'heroicon-o-trophy'],
            ['label' => 'Works', 'url' => WorkResource::getUrl('index'), 'icon' => 'heroicon-o-photo'],
            ['label' => 'Site texts', 'url' => SiteTexts::getUrl(), 'icon' => 'heroicon-o-document-text'],
            ['label' => 'Open the site', 'url' => rtrim(config('app.frontend_url'), '/').'/'.(Filament::getTenant()?->link ?? ''), 'icon' => 'heroicon-o-arrow-top-right-on-square', 'external' => true],
        ];

        if (auth()->user()?->is_admin()) {
            array_splice($links, 2, 0, [['label' => 'New contest', 'url' => ContestResource::getUrl('create'), 'icon' => 'heroicon-o-plus']]);
        }

        return $links;
    }

    public function greeting(): string
    {
        $hour = now()->hour;

        return ($hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening'))
            .', '.(auth()->user()?->first_name ?: 'welcome');
    }
}
