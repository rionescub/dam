<?php

namespace App\Filament\Widgets;

use App\Filament\Support\Tenant;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Running / closing / upcoming contests (Nova's contest cards). */
class ContestCounts extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected function getStats(): array
    {
        $contests = fn () => Tenant::contests();

        return [
            Stat::make('Open for submissions', $contests()->where('start_date', '<=', now())->where('end_date', '>', now())->count()),
            Stat::make('Closing within 7 days', $contests()->where('end_date', '>=', now())->where('end_date', '<', now()->addDays(7))->count()),
            Stat::make('Starting within 14 days', $contests()->where('start_date', '>=', now())->where('start_date', '<=', now()->addDays(14))->count()),
        ];
    }
}
