<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Contests\ContestResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Works\WorkResource;
use App\Filament\Support\Tenant;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** The dashboard's numbers (Nova's dashboard cards), for the country in the URL. */
class DashboardStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $open = Tenant::contests()->submissionOpen()->count();
        $judging = Tenant::contests()->judgingOpen()->count();
        $works = $this->lastDays(Tenant::works(), 'works.created_at');
        $users = $this->lastDays(Tenant::users(), 'users.created_at');

        return [
            Stat::make('Open for submissions', $open)
                ->description($open === 1 ? '1 contest takes works now' : "{$open} contests take works now")
                ->icon('heroicon-o-inbox-arrow-down')
                ->color($open ? 'success' : 'gray')
                ->url(ContestResource::getUrl('index')),
            Stat::make('Being judged', $judging)
                ->description('Judges score on the site')
                ->icon('heroicon-o-star')
                ->color($judging ? 'warning' : 'gray')
                ->url(ContestResource::getUrl('index')),
            Stat::make('New works', $works['total'])
                ->description('Last 30 days')
                ->icon('heroicon-o-photo')
                ->chart($works['daily'])
                ->color('primary')
                ->url(WorkResource::getUrl('index')),
            Stat::make('New accounts', $users['total'])
                ->description('Last 30 days')
                ->icon('heroicon-o-user-plus')
                ->chart($users['daily'])
                ->color('primary')
                ->url(UserResource::getUrl('index')),
        ];
    }

    /** @return array{total: int, daily: list<int>} */
    protected function lastDays(Builder $query, string $column, int $days = 30): array
    {
        $since = Carbon::today()->subDays($days - 1);
        $byDay = $query->where($column, '>=', $since)->pluck($column)
            ->countBy(fn ($at) => Carbon::parse($at)->toDateString());

        $daily = [];
        for ($d = $since->copy(); $d->lte(Carbon::today()); $d->addDay()) {
            $daily[] = (int) ($byDay[$d->toDateString()] ?? 0);
        }

        return ['total' => array_sum($daily), 'daily' => $daily];
    }
}
