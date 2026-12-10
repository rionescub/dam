<?php

namespace App\Filament\Resources\Galleries\Pages;

use App\Filament\Concerns\TeamField;
use App\Filament\Resources\Galleries\GalleryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageGalleries extends ManageRecords
{
    protected static string $resource = GalleryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add picture')
                ->using(function (array $data) {
                    $record = new ($this->getModel());
                    $record->forceFill(TeamField::fill($data))->save();

                    return $record;
                }),
        ];
    }
}
