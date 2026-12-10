<?php

namespace App\Filament\Resources\Works\RelationManagers;

use App\Models\Score;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The judges' scores of this work. Admins can correct a score or reopen a
 * finalized one (a judge who finalized by mistake), as in Nova.
 */
class ScoresRelationManager extends RelationManager
{
    protected static string $relationship = 'scores';

    protected static ?string $title = 'Judges\' scores';

    public function form(Schema $schema): Schema
    {
        $criterion = fn (string $name, string $label) => TextInput::make($name)
            ->label($label)->numeric()->integer()->minValue(0)->maxValue(10)->required()
            ->helperText('0 = not scored, 1–10.');

        return $schema
            ->columns(3)
            ->components([
                $criterion('creativity_score', 'Creativity'),
                $criterion('link_score', 'Link to the theme'),
                $criterion('aesthetic_score', 'Aesthetics'),
                Toggle::make('is_finalized')
                    ->label('Finalized')
                    ->helperText('A finalized score can no longer be changed by the judge.')
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitle(fn (Score $record) => 'score of '.($record->user?->email ?? 'a judge'))
            ->columns([
                TextColumn::make('user.email')->label('Judge')
                    ->description(fn (Score $record) => trim(($record->user->first_name ?? '').' '.($record->user->last_name ?? '')) ?: null),
                TextColumn::make('creativity_score')->label('Creativity')->alignEnd(),
                TextColumn::make('link_score')->label('Link')->alignEnd(),
                TextColumn::make('aesthetic_score')->label('Aesthetics')->alignEnd(),
                TextColumn::make('total_score')->label('Total')->weight('bold')->alignEnd(),
                IconColumn::make('is_finalized')->label('Finalized')->boolean(),
                TextColumn::make('updated_at')->label('Last change')->since()->toggleable(),
            ])
            ->recordActions([
                Action::make('reopen')
                    ->label('Reopen')
                    ->icon(Heroicon::OutlinedLockOpen)
                    ->visible(fn (Score $record) => $record->is_finalized && auth()->user()->can('update', $record))
                    ->requiresConfirmation()
                    ->modalDescription('The judge can change this score again and finalize it once more.')
                    ->action(function (Score $record) {
                        $record->forceFill(['is_finalized' => false])->save();
                        Notification::make()->title('Score reopened')->success()->send();
                    }),
                EditAction::make()->using(function (Score $record, array $data) {
                    $record->forceFill($data)->save(); // total_score is summed in Score::saving

                    return $record;
                }),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('Not scored yet')
            ->emptyStateDescription('Scores appear here as the judges score this work on the site.');
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
