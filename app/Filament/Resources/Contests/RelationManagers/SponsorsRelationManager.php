<?php

namespace App\Filament\Resources\Contests\RelationManagers;

use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Sponsors shown on this contest's diplomas. */
class SponsorsRelationManager extends RelationManager
{
    protected static string $relationship = 'sponsors';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->sponsors()->count();
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                ImageColumn::make('image')->disk('public')->label('Logo')->imageHeight(32),
                TextColumn::make('name')->searchable(),
                TextColumn::make('type')->badge(),
            ])
            ->headerActions([
                AttachAction::make()
                    ->label('Add sponsor')
                    ->preloadRecordSelect()
                    ->recordSelectOptionsQuery(fn (Builder $query) => $query->where('sponsors.team_id', $this->getOwnerRecord()->team_id)),
            ])
            ->recordActions([
                DetachAction::make()->label('Remove'),
            ])
            ->toolbarActions([
                DetachBulkAction::make()->label('Remove selected'),
            ])
            ->emptyStateHeading('No sponsors')
            ->emptyStateDescription('Optional. Sponsors added here are printed on the diplomas.');
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
