<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

/** The first page after signing in: welcome, numbers, what needs doing. */
class Dashboard extends BaseDashboard
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $title = 'Home';

    protected static ?string $navigationLabel = 'Home';

    public function getColumns(): int|array
    {
        return 1;
    }
}
