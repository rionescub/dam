<?php

namespace App\Filament\Actions\Contests;

use App\Filament\Resources\Contests\ContestResource;
use App\Models\Contest;
use App\Services\ContestDuplicator;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

/**
 * Next year's contest from this one, instead of re-dating it (#12). Opens
 * the copy, so its dates can be checked right away.
 */
class DuplicateForNewYearAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'duplicateForNewYear';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Duplicate for new year')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->visible(fn () => auth()->user()?->is_admin())
            ->requiresConfirmation()
            ->modalHeading('Duplicate for new year')
            ->modalDescription(fn (Contest $record) => 'Create "'.ContestDuplicator::nextYearName($record).'" with the same settings, judges and sponsors, and every date one year later?')
            ->modalSubmitActionLabel('Duplicate')
            ->action(function (Contest $record, $livewire) {
                try {
                    $copy = app(ContestDuplicator::class)->duplicate($record, auth()->id());
                } catch (RuntimeException $e) {
                    Notification::make()->title('Not duplicated')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()
                    ->title("Created \"{$copy->name}\"")
                    ->body('Check its dates before it opens.')
                    ->success()
                    ->send();

                $livewire->redirect(ContestResource::getUrl('view', ['record' => $copy]));
            });
    }
}
