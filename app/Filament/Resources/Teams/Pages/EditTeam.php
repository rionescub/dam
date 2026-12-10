<?php

namespace App\Filament\Resources\Teams\Pages;

use App\Filament\Concerns\SavesFormFieldsOnly;
use App\Filament\Resources\Teams\TeamResource;
use Filament\Resources\Pages\EditRecord;

class EditTeam extends EditRecord
{
    use SavesFormFieldsOnly;

    protected static string $resource = TeamResource::class;
}
