<?php

namespace App\Filament\Resources\Contests\RelationManagers;

use App\Models\Score;
use App\Models\User;
use App\Models\Work;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The contest's judges (contest_user) and how far each one is with scoring.
 */
class JudgesRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static ?string $title = 'Judges';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->users()->count();
    }

    public function table(Table $table): Table
    {
        $works = fn () => Work::withoutGlobalScopes()->whereNull('deleted_at')->where('contest_id', $this->getOwnerRecord()->getKey());
        $scores = fn (User $judge) => Score::withoutGlobalScopes()->whereNull('deleted_at')
            ->where('user_id', $judge->id)->whereIn('work_id', $works()->select('id'));

        return $table
            ->recordTitle(fn (User $record) => trim("{$record->first_name} {$record->last_name}") ?: $record->email)
            ->columns([
                TextColumn::make('name')
                    ->label('Judge')
                    ->state(fn (User $record) => trim("{$record->first_name} {$record->last_name}") ?: '—')
                    ->description(fn (User $record) => $record->email)
                    ->searchable(['first_name', 'last_name', 'email']),
                TextColumn::make('role')->badge()->color(fn ($state) => $state === 'judge' ? 'info' : 'warning')
                    ->tooltip(fn ($state) => $state === 'judge' ? null : 'Only judges can score. Change the role on the user to let them score.'),
                TextColumn::make('scored')
                    ->label('Scored')
                    ->state(fn (User $record) => $scores($record)->count().' / '.$works()->count()),
                TextColumn::make('finalized')
                    ->label('Finalized')
                    ->state(fn (User $record) => $scores($record)->where('is_finalized', true)->count()),
            ])
            ->headerActions([
                AttachAction::make()
                    ->label('Add judge')
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['first_name', 'last_name', 'email'])
                    // Judges of this country only
                    ->recordSelectOptionsQuery(fn (Builder $query) => $query
                        ->where('role', 'judge')
                        ->where('current_team_id', $this->getOwnerRecord()->team_id)),
            ])
            ->recordActions([
                DetachAction::make()->label('Remove'),
            ])
            ->toolbarActions([
                DetachBulkAction::make()->label('Remove selected'),
            ])
            ->emptyStateHeading('No judges yet')
            ->emptyStateDescription('Add the judges who score this contest. They need the "judge" role.');
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
