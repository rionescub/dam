<?php

namespace App\Filament\Resources\Works\Pages;

use App\Filament\Resources\Works\WorkResource;
use App\Support\WorkQueries;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListWorks extends ListRecords
{
    protected static string $resource = WorkResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add a work'),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All works'),
            // Nova's "Top 3 per category" lens (#45)
            'top3' => Tab::make('Top 3 per category')
                ->modifyQueryUsing(fn (Builder $query) => WorkQueries::topThree($query)),
        ];
    }
}
