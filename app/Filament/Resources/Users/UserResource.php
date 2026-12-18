<?php

namespace App\Filament\Resources\Users;

use App\Filament\Actions\CsvExportBulkAction;
use App\Filament\Actions\Users\ResendConfirmationEmailAction;
use App\Filament\Actions\Users\ViewFrontEndAsUserAction;
use App\Filament\Concerns\ScopedByTeamScopes;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\Team;
use App\Models\User;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

/**
 * People of this country: participants, judges, organizers and admins.
 * Admins manage only their own country's users and never superadmins; only
 * superadmins give the superadmin role (#36, UserPolicy).
 */
class UserResource extends Resource
{
    use ScopedByTeamScopes;

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Users';

    protected static ?string $recordTitleAttribute = 'email';

    /** Users have no team scope: everyone (superadmins too) sees the country in the URL. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->where('users.current_team_id', auth()->user()?->current_team_id);
    }

    protected static function constrainToTenant(Builder $query, $user): Builder
    {
        return $query; // getEloquentQuery() already limits to the country
    }

    /** @return array<string, string> */
    public static function roleOptions(): array
    {
        $roles = [
            'admin' => 'Admin',
            'organizer' => 'Organizer',
            'judge' => 'Judge',
            'teacher' => 'Teacher',
            'contestant' => 'Contestant',
            'user' => 'User',
        ];

        return auth()->user()?->is_super_admin() ? ['superadmin' => 'Superadmin'] + $roles : $roles;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('first_name')->required()->maxLength(255),
                TextInput::make('last_name')->required()->maxLength(255),
                TextInput::make('email')->email()->required()->maxLength(254)
                    ->unique(table: 'users', column: 'email', ignoreRecord: true),
                Select::make('role')
                    ->options(fn () => self::roleOptions())
                    ->required()
                    ->native(false)
                    // The form only offers allowed roles; the rule refuses any other value sent (#36)
                    ->rule(fn () => Rule::in(array_keys(self::roleOptions())))
                    ->helperText('Judges score works on the site. Organizers and admins use this admin; only admins manage users.'),
                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->rule(Password::defaults())
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->helperText(fn (string $operation) => $operation === 'edit' ? 'Leave empty to keep the current password.' : null),
                Select::make('current_team_id')
                    ->label('Country')
                    ->options(fn () => Team::query()->orderBy('name')->pluck('name', 'id'))
                    ->visible(fn () => auth()->user()?->is_super_admin())
                    ->native(false),
                Toggle::make('further_communications')->label('Wants news by email'),
                DateTimePicker::make('email_verified_at')
                    ->label('Email verified at')
                    ->default(now())
                    ->visibleOn('create')
                    ->helperText('Users created here can log in straight away.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->state(fn (User $record) => trim("{$record->first_name} {$record->last_name}") ?: '—')
                    ->description(fn (User $record) => $record->email)
                    ->searchable(['first_name', 'last_name', 'email'])
                    ->sortable(['last_name']),
                TextColumn::make('role')
                    ->badge()
                    ->formatStateUsing(fn ($state) => ucfirst((string) $state))
                    ->color(fn ($state) => match ($state) {
                        'superadmin', 'admin' => 'danger',
                        'organizer' => 'warning',
                        'judge' => 'info',
                        default => 'gray',
                    })
                    ->sortable(),
                IconColumn::make('email_verified_at')->label('Verified')->boolean()
                    ->state(fn (User $record) => $record->email_verified_at !== null),
                IconColumn::make('further_communications')->label('News')->boolean()->toggleable(),
                TextColumn::make('created_at')->label('Registered')->dateTime('j M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')->options(fn () => self::roleOptions()),
                TernaryFilter::make('verified')
                    ->label('Verified')
                    ->nullable()
                    ->attribute('email_verified_at')
                    ->trueLabel('Verified')
                    ->falseLabel('Not verified'),
                TrashedFilter::make()->visible(fn () => auth()->user()?->is_admin()),
            ])
            ->recordActions([
                ViewFrontEndAsUserAction::make(),
                ResendConfirmationEmailAction::make(),
                EditAction::make()->using(function (User $record, array $data) {
                    $record->forceFill($data)->save();

                    return $record;
                }),
                DeleteAction::make(),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    CsvExportBulkAction::make()->columns([
                        'id', 'first_name', 'last_name', 'email', 'role', 'created_at', 'email_verified_at',
                    ]),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}
