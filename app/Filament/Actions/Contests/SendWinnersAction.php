<?php

namespace App\Filament\Actions\Contests;

use App\Filament\Resources\Works\WorkResource;
use App\Models\Contest;
use App\Services\InternationalContestSender;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Copies the contest's first-place works into the open international
 * contest, then opens the Works list on what was sent (#14, #22).
 */
class SendWinnersAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'sendWinners';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $sender = fn () => app(InternationalContestSender::class);

        $this->label('Send winners to international')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->visible(fn () => auth()->user()?->is_admin())
            ->disabled(fn (Contest $record) => ! $sender()->canSend($record))
            ->tooltip(fn (Contest $record) => $sender()->sendBlockedReason($record))
            ->requiresConfirmation()
            ->modalHeading('Send winners to international')
            ->modalDescription(function (Contest $record) use ($sender) {
                $target = $sender()->targetContest();
                $count = $target ? $sender()->unsentWinners($record, $target)->count() : 0;

                return "Copy {$count} first-place work(s) of this contest into ".($target->name ?? 'the international contest').'? Ranks of this contest can no longer be recalculated afterwards.';
            })
            ->modalSubmitActionLabel('Send')
            ->action(function (Contest $record, $livewire) use ($sender) {
                $target = $sender()->targetContest();

                if ($reason = $sender()->sendBlockedReason($record)) {
                    Notification::make()->title('Nothing sent')->body($reason)->danger()->send();

                    return;
                }

                $sent = $sender()->send($record, $target)->count();

                Notification::make()
                    ->title("Sent {$sent} winning works to {$target->name}")
                    ->success()
                    ->send();

                $works = WorkResource::class;

                if (class_exists($works)) {
                    $livewire->redirect($works::getUrl('index', ['filters' => ['sent_from' => ['value' => $record->id]]]));
                }
            });
    }
}
