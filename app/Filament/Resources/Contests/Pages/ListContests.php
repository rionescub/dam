<?php

namespace App\Filament\Resources\Contests\Pages;

use App\Filament\Resources\Contests\ContestResource;
use App\Filament\Widgets\ContestCounts;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListContests extends ListRecords
{
    protected static string $resource = ContestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New contest'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ContestCounts::class,
        ];
    }
}
