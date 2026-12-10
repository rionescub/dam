<?php

namespace App\Filament\Resources\Diplomas\Pages;

use App\Filament\Resources\Diplomas\DiplomaResource;
use App\Models\Work;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDiplomas extends ManageRecords
{
    protected static string $resource = DiplomaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add diploma')
                ->mutateDataUsing(function (array $data) {
                    $data['user_id'] = Work::query()->whereKey($data['work_id'])->value('user_id');

                    return $data;
                }),
        ];
    }
}
