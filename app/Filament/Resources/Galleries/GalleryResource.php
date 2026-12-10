<?php

namespace App\Filament\Resources\Galleries;

use App\Filament\Concerns\ScopedByTeamScopes;
use App\Filament\Concerns\TeamField;
use App\Filament\Resources\Galleries\Pages\ManageGalleries;
use App\Models\Gallery;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Works of past years shown in the site's Gallery, added by hand. */
class GalleryResource extends Resource
{
    use ScopedByTeamScopes;

    protected static ?string $model = Gallery::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Site content';

    protected static ?string $navigationLabel = 'Gallery';

    protected static ?string $modelLabel = 'gallery picture';

    protected static ?string $pluralModelLabel = 'Gallery';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'title';

    /** Gallery has no team scope: everyone sees the country in the URL. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('galleries.team_id', auth()->user()?->current_team_id);
    }

    protected static function constrainToTenant(Builder $query, $user): Builder
    {
        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('title')->required()->maxLength(255),
                TextInput::make('contestant')->label('Participant')->required()->maxLength(255),
                TextInput::make('year')->numeric()->integer()->minValue(2000)->maxValue(2100)->default(now()->year)->required(),
                TeamField::make(),
                FileUpload::make('image')
                    ->image()
                    ->disk('public')
                    ->directory('old')
                    ->visibility('public')
                    ->maxSize(8192)
                    ->required()
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('year', 'desc')
            ->contentGrid(['md' => 2, 'xl' => 4])
            ->columns([
                Stack::make([
                    ImageColumn::make('image')->disk('public')->imageHeight(160)->extraImgAttributes(['style' => 'object-fit:cover;width:100%;border-radius:8px', 'loading' => 'lazy']),
                    TextColumn::make('title')->weight('bold')->searchable(['title', 'contestant']),
                    TextColumn::make('contestant')->color('gray'),
                    TextColumn::make('year')->badge()->sortable(),
                ])->space(2),
            ])
            ->filters([
                SelectFilter::make('year')->options(fn () => Gallery::query()
                    ->where('team_id', auth()->user()?->current_team_id)
                    ->distinct()->orderByDesc('year')->pluck('year', 'year')->all()),
            ])
            ->recordActions([
                EditAction::make()->mutateDataUsing(fn (array $data) => TeamField::fill($data))
                    ->using(function (Gallery $record, array $data) {
                        $record->forceFill($data)->save();

                        return $record;
                    }),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('The gallery is empty')
            ->emptyStateDescription('Pictures added here show in the site\'s Gallery.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageGalleries::route('/'),
        ];
    }
}
