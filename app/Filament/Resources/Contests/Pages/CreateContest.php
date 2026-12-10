<?php

namespace App\Filament\Resources\Contests\Pages;

use App\Filament\Concerns\SavesFormFieldsOnly;
use App\Filament\Resources\Contests\ContestResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;

class CreateContest extends CreateRecord
{
    use SavesFormFieldsOnly;

    protected static string $resource = ContestResource::class;

    /** A new contest belongs to the country in the URL and to the admin who made it. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['team_id'] = Filament::getTenant()->getKey();
        $data['user_id'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->record]);
    }
}
