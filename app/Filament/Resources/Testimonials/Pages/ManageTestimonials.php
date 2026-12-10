<?php

namespace App\Filament\Resources\Testimonials\Pages;

use App\Filament\Concerns\TeamField;
use App\Filament\Resources\Testimonials\TestimonialsResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTestimonials extends ManageRecords
{
    protected static string $resource = TestimonialsResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add testimonial')
                ->using(function (array $data) {
                    $record = new ($this->getModel());
                    $record->forceFill(TeamField::fill($data))->save();

                    return $record;
                }),
        ];
    }
}
