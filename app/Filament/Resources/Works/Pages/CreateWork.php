<?php

namespace App\Filament\Resources\Works\Pages;

use App\Filament\Concerns\ChecksVideoLink;
use App\Filament\Concerns\SavesFormFieldsOnly;
use App\Filament\Resources\Works\WorkResource;
use Filament\Resources\Pages\CreateRecord;

class CreateWork extends CreateRecord
{
    use ChecksVideoLink, SavesFormFieldsOnly;

    protected static string $resource = WorkResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->withVideoCheck($data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->record]);
    }
}
