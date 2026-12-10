<?php

namespace App\Filament\Resources\Contests\Pages;

use App\Filament\Concerns\SavesFormFieldsOnly;
use App\Filament\Resources\Contests\ContestResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditContest extends EditRecord
{
    use SavesFormFieldsOnly;

    protected static string $resource = ContestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make()
                ->modalDescription('The contest and its works disappear from the site and the admin. Admins can restore it from the list (filter "Deleted").'),
            RestoreAction::make(),
            ForceDeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->record]);
    }
}
