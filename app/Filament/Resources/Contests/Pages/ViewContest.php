<?php

namespace App\Filament\Resources\Contests\Pages;

use App\Filament\Actions\Contests\DuplicateForNewYearAction;
use App\Filament\Actions\Contests\RecalculateResultsAction;
use App\Filament\Actions\Contests\SendWinnersAction;
use App\Filament\Resources\Contests\ContestResource;
use App\Filament\Resources\Contests\Schemas\ContestInfolist;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewContest extends ViewRecord
{
    protected static string $resource = ContestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('works')
                ->label('Works')
                ->icon(Heroicon::OutlinedPhoto)
                ->color('gray')
                ->url(fn () => ContestInfolist::worksUrl($this->record))
                ->visible(fn () => ContestInfolist::worksUrl($this->record) !== null),
            RecalculateResultsAction::make(),
            SendWinnersAction::make(),
            EditAction::make(),
            ActionGroup::make([
                DuplicateForNewYearAction::make(),
            ]),
        ];
    }
}
