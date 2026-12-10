<?php

namespace App\Filament\Resources\Sponsors\Pages;

use App\Filament\Concerns\TeamField;
use App\Filament\Resources\Sponsors\SponsorResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSponsors extends ManageRecords
{
    protected static string $resource = SponsorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add sponsor')
                ->using(function (array $data) {
                    $record = new ($this->getModel());
                    $record->forceFill(TeamField::fill($data))->save();

                    return $record;
                }),
        ];
    }
}
