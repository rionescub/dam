<?php

namespace App\Filament\Resources\Blogs\Pages;

use App\Filament\Concerns\SavesFormFieldsOnly;
use App\Filament\Resources\Blogs\BlogResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBlog extends CreateRecord
{
    use SavesFormFieldsOnly;

    protected static string $resource = BlogResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + [
            'user_id' => auth()->id(),
            'team_id' => auth()->user()->current_team_id,
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
