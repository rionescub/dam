<?php

namespace App\Filament\Resources\Works\Pages;

use App\Filament\Concerns\ChecksVideoLink;
use App\Filament\Concerns\SavesFormFieldsOnly;
use App\Filament\Resources\Works\WorkResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditWork extends EditRecord
{
    use ChecksVideoLink, SavesFormFieldsOnly;

    protected static string $resource = WorkResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->withVideoCheck($data, $this->record->video_url);
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make()->modalDescription('The work and its participant details disappear from the site and the judges\' list. Admins can restore it (filter "Deleted").'),
            RestoreAction::make(),
            ForceDeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->record]);
    }
}
