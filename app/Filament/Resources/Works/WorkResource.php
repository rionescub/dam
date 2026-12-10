<?php

namespace App\Filament\Resources\Works;

use App\Filament\Concerns\ScopedByTeamScopes;
use App\Filament\Resources\Works\Pages\CreateWork;
use App\Filament\Resources\Works\Pages\EditWork;
use App\Filament\Resources\Works\Pages\ListWorks;
use App\Filament\Resources\Works\Pages\ViewWork;
use App\Filament\Resources\Works\RelationManagers\ScoresRelationManager;
use App\Filament\Resources\Works\Schemas\WorkForm;
use App\Filament\Resources\Works\Schemas\WorkInfolist;
use App\Filament\Resources\Works\Tables\WorksTable;
use App\Models\Work;
use App\Scopes\CurrentTeam;
use App\Scopes\WorkVisibleToTeam;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/**
 * Works and their participant details in one place (#42): Work Details are
 * shown and edited on the work itself.
 */
class WorkResource extends Resource
{
    use ScopedByTeamScopes;

    protected static ?string $model = Work::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = 'Contest';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        // The international copies' contest belongs to the EN team: load it anyway for its name
        $query = parent::getEloquentQuery()->with([
            'contest' => fn ($q) => $q->withoutGlobalScope(CurrentTeam::class),
            'user',
            'details',
            'sourceWork.contest' => fn ($q) => $q->withoutGlobalScope(CurrentTeam::class),
        ]);

        // Everyone, as in Nova: the team's works plus their international
        // copies (#22). For superadmins (who skip the model scope) this is the
        // country in the URL, which is their current team for the request.
        return $user ? WorkVisibleToTeam::constrain($query, $user) : $query;
    }

    public static function form(Schema $schema): Schema
    {
        return WorkForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return WorkInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return WorksTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ScoresRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorks::route('/'),
            'create' => CreateWork::route('/create'),
            'view' => ViewWork::route('/{record}'),
            'edit' => EditWork::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'title_en', 'details.full_name', 'details.school', 'user.email'];
    }

    public static function getGlobalSearchResultDetails($record): array
    {
        return array_filter([
            'Participant' => $record->details?->full_name,
            'Contest' => $record->contest?->name,
        ]);
    }

    /** The EN team's lists (and superadmins') are where works sent from national contests show up. */
    public static function listsInternationalCopies(): bool
    {
        $user = auth()->user();

        return $user && ($user->is_super_admin() || $user->currentTeam?->link === 'en'
            || Filament::getTenant()?->link === 'en');
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
