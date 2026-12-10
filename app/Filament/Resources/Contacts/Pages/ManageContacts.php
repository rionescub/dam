<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Filament\Concerns\TeamField;
use App\Filament\Resources\Contacts\ContactResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageContacts extends ManageRecords
{
    protected static string $resource = ContactResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add message')
                ->using(function (array $data) {
                    $record = new ($this->getModel());
                    $record->forceFill(TeamField::fill($data))->save();

                    return $record;
                }),
        ];
    }
}
