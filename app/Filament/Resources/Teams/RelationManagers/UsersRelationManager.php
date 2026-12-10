<?php

namespace App\Filament\Resources\Teams\RelationManagers;

use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Users who can switch to this country (besides those whose current country it is). */
class UsersRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static ?string $title = 'Members';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('email')
            ->columns([
                TextColumn::make('email')->searchable(),
                TextColumn::make('first_name')->label('First name'),
                TextColumn::make('last_name')->label('Last name'),
                TextColumn::make('role')->badge(),
            ])
            ->headerActions([
                AttachAction::make()->label('Add member')->recordSelectSearchColumns(['email', 'first_name', 'last_name']),
            ])
            ->recordActions([DetachAction::make()->label('Remove')])
            ->toolbarActions([DetachBulkAction::make()->label('Remove selected')])
            ->emptyStateDescription('Admins who also manage this country. Users whose current country this is don\'t need to be added.');
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
