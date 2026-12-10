<?php

namespace App\Filament\Actions\Users;

use App\Models\User;
use App\Services\Impersonation;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Opens the site as this user, read-only, in a new tab (#16): a one-time
 * code the site exchanges for a 2-hour read-only token.
 */
class ViewFrontEndAsUserAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'viewFrontEndAs';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('View site as this user')
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->visible(fn (User $record) => app(Impersonation::class)->canImpersonate(auth()->user(), $record))
            ->action(function (User $record, $livewire) {
                $impersonation = app(Impersonation::class);
                $admin = auth()->user();

                if (! $impersonation->canImpersonate($admin, $record)) {
                    Notification::make()->title('You cannot view the site as this user.')->danger()->send();

                    return;
                }

                $link = $record->currentTeam?->link ?? $admin->currentTeam?->link ?? 'en';
                $code = $impersonation->issueCode($admin, $record);
                $url = rtrim(config('app.frontend_url'), '/')."/{$link}/impersonate?code={$code}";

                $livewire->js('window.open('.json_encode($url, JSON_UNESCAPED_SLASHES).', "_blank")');

                // The browser may block a tab opened after the server answers:
                // the link opens it by hand (the code works once, for a minute)
                Notification::make()
                    ->title('Opening the site as '.trim("{$record->first_name} {$record->last_name}"))
                    ->body('If no new tab opened, use the link. It works once, within a minute.')
                    ->actions([
                        Action::make('open')->label('Open the site')->url($url, true)->button(),
                    ])
                    ->persistent()
                    ->success()
                    ->send();
            });
    }
}
