<?php

namespace App\Filament\Resources\Sponsors;

use App\Filament\Concerns\ScopedByTeamScopes;
use App\Filament\Concerns\TeamField;
use App\Filament\Resources\Sponsors\Pages\ManageSponsors;
use App\Models\Sponsor;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Sponsors and partners of the site's Sponsors page; the ones linked to a contest go on its diplomas. */
class SponsorResource extends Resource
{
    use ScopedByTeamScopes;

    protected static ?string $model = Sponsor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Site content';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public const TYPES = ['sponsor' => 'Sponsor', 'partner' => 'Partner', 'supporter' => 'Supporter'];

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->required()->maxLength(255),
                Select::make('type')->options(self::TYPES)->native(false),
                TextInput::make('url')->label('Website')->url()->maxLength(255)->placeholder('https://'),
                TeamField::make(),
                FileUpload::make('image')
                    ->label('Logo')
                    ->image()
                    ->disk('public')
                    ->directory('sponsors')
                    ->visibility('public')
                    ->maxSize(4096)
                    ->columnSpanFull(),
                Select::make('contests')
                    ->label('On the diplomas of')
                    ->relationship('contests', 'name', fn (Builder $query) => $query
                        ->where('contests.team_id', auth()->user()?->current_team_id)->orderByDesc('start_date'))
                    ->multiple()
                    ->preload()
                    ->helperText('Optional. Contests whose diplomas print this sponsor.')
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                ImageColumn::make('image')->disk('public')->label('Logo')->imageHeight(36),
                TextColumn::make('name')->weight('bold')->searchable()->sortable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => self::TYPES[$state] ?? $state)->placeholder('—'),
                TextColumn::make('url')->label('Website')->url(fn ($state) => $state, true)->limit(40)->toggleable(),
                TextColumn::make('contests_count')->counts('contests')->label('Contests')->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('type')->options(self::TYPES),
            ])
            ->recordActions([
                EditAction::make()->mutateDataUsing(fn (array $data) => TeamField::fill($data))
                    ->using(function (Sponsor $record, array $data) {
                        $record->forceFill($data)->save();

                        return $record;
                    }),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('No sponsors')
            ->emptyStateDescription('Sponsors added here show on the site\'s Sponsors page.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSponsors::route('/'),
        ];
    }
}
