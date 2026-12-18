<?php

namespace App\Filament\Actions\Users;

use App\Mail\UserConfirmationMail;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Sends the confirmation email again to a user who has not confirmed their
 * address yet: they cannot log in until they open the link in it.
 */
class ResendConfirmationEmailAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'resendConfirmation';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Resend confirmation email')
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('gray')
            ->visible(fn (User $record) => $record->email_verified_at === null
                && ! $record->trashed()
                && auth()->user()?->can('view', $record))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedEnvelope)
            ->modalIconColor('primary')
            ->modalHeading('Resend the confirmation email?')
            ->modalDescription(fn (User $record) => "{$record->email} gets a new email with the link that activates the account.")
            ->modalSubmitActionLabel('Send')
            ->action(function (User $record) {
                // Users made before tokens existed, or by hand, may have none
                if (blank($record->email_verification_token)) {
                    $record->forceFill(['email_verification_token' => Str::random(32)])->save();
                }

                // Always the real front end, like the password reset link
                $link = $record->currentTeam?->link ?? 'en';
                $url = rtrim(config('app.frontend_url'), '/')."/{$link}/verify-email?token={$record->email_verification_token}";

                try {
                    Mail::to($record->email)->send(new UserConfirmationMail($record, $url));
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()
                        ->title('The email could not be sent')
                        ->body('The mail server refused it. Try again later.')
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()->title("Confirmation email sent to {$record->email}")->success()->send();
            });
    }
}
