<?php

namespace App\Filament\Resources\Teams;

use App\Filament\Resources\Teams\Pages\CreateTeam;
use App\Filament\Resources\Teams\Pages\EditTeam;
use App\Filament\Resources\Teams\Pages\ListTeams;
use App\Filament\Resources\Teams\RelationManagers\UsersRelationManager;
use App\Models\Team;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

/** Countries (each with its own site address, contests and admins). Superadmins only (TeamPolicy). */
class TeamResource extends Resource
{
    protected static ?string $model = Team::class;

    protected static ?string $slug = 'countries';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeEuropeAfrica;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Countries';

    protected static ?string $modelLabel = 'country';

    protected static ?int $navigationSort = 90;

    protected static ?string $recordTitleAttribute = 'name';

    /** All countries, whichever is in the URL. */
    public static function isScopedToTenant(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set, ?string $state, string $operation) => $operation === 'create' && blank($get('link'))
                        ? $set('link', Str::slug((string) $state)) : null),
                TextInput::make('link')
                    ->label('Site address')
                    ->prefix(rtrim(config('app.frontend_url'), '/').'/')
                    ->required()
                    ->maxLength(50)
                    ->regex('/^[a-zA-Z0-9\-]+$/')
                    // Taken by the admin's own addresses (old Nova links)
                    ->notIn(['resources', 'nova-settings', 'dashboards', 'login', 'logout'])
                    ->unique(table: 'teams', column: 'link', ignoreRecord: true)
                    ->dehydrateStateUsing(fn (string $state) => Str::slug($state, '-'))
                    ->helperText('Letters, digits and dashes, e.g. "ro". Changing it changes the country\'s site address.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable(['name', 'link'])->sortable(),
                TextColumn::make('link')->label('Site address')
                    ->url(fn (Team $record) => rtrim(config('app.frontend_url'), '/').'/'.$record->link, true)->sortable(),
                TextColumn::make('contests_count')->counts('contests')->label('Contests')->alignEnd(),
                TextColumn::make('users_count')->counts('users')->label('Members')->alignEnd(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [UsersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTeams::route('/'),
            'create' => CreateTeam::route('/create'),
            'edit' => EditTeam::route('/{record}/edit'),
        ];
    }
}
