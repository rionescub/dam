<?php

namespace App\Filament\Resources\Testimonials;

use App\Filament\Concerns\ScopedByTeamScopes;
use App\Filament\Resources\Testimonials\Pages\ManageTestimonials;
use App\Models\Testimonials;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Quotes from participants and teachers shown on the site's home page. */
class TestimonialsResource extends Resource
{
    use ScopedByTeamScopes;

    protected static ?string $model = Testimonials::class;

    protected static ?string $slug = 'testimonials';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static string|UnitEnum|null $navigationGroup = 'Site content';

    protected static ?string $navigationLabel = 'Testimonials';

    protected static ?string $modelLabel = 'testimonial';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('location')->required()->maxLength(255)->helperText('City or school, shown under the name.'),
                Textarea::make('text')->label('What they said')->required()->rows(4)->columnSpanFull(),
                Select::make('rating')
                    ->options([5 => '★★★★★ (5)', 4 => '★★★★ (4)', 3 => '★★★ (3)', 2 => '★★ (2)', 1 => '★ (1)'])
                    ->default(5)
                    ->required()
                    ->native(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable(['name', 'location'])->sortable()
                    ->description(fn (Testimonials $record) => $record->location),
                TextColumn::make('text')->label('What they said')->limit(80)->wrap(),
                TextColumn::make('rating')->formatStateUsing(fn ($state) => str_repeat('★', (int) $state))->color('warning')->sortable(),
            ])
            ->recordActions([
                EditAction::make()->using(function (Testimonials $record, array $data) {
                    $record->forceFill($data)->save();

                    return $record;
                }),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('No testimonials')
            ->emptyStateDescription('Testimonials show on the site\'s home page.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTestimonials::route('/'),
        ];
    }
}
