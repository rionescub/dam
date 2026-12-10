<?php

namespace App\Filament\Actions\Contests;

use App\Models\Contest;
use App\Nova\Actions\RecalculateResults;
use App\Services\ContestResultsCalculator;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Ranks the contest and makes its diplomas now (the same as the scheduled
 * contest:update-results). Shown to admins; greyed out with the reason
 * until it can run (#21).
 */
class RecalculateResultsAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'recalculateResults';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $calculator = fn () => app(ContestResultsCalculator::class);

        $this->label('Recalculate results')
            ->icon(Heroicon::OutlinedCalculator)
            ->visible(fn () => auth()->user()?->is_admin())
            ->disabled(fn (Contest $record) => ! $calculator()->canRecalculate($record))
            ->tooltip(fn (Contest $record) => $calculator()->recalculateBlockedReason($record))
            ->requiresConfirmation()
            ->modalHeading('Recalculate results')
            ->modalDescription(fn (Contest $record) => RecalculateResults::confirmTextFor($calculator()->unfinalizedScoreCount($record)))
            ->modalSubmitActionLabel('Recalculate')
            ->action(function (Contest $record) use ($calculator) {
                if ($reason = $calculator()->recalculateBlockedReason($record)) {
                    Notification::make()->title('Not recalculated')->body($reason)->danger()->send();

                    return;
                }

                $count = $calculator()->calculate($record);

                Notification::make()
                    ->title('Results recalculated')
                    ->body("Ranks and diplomas of {$count} works are up to date.")
                    ->success()
                    ->send();
            });
    }
}
