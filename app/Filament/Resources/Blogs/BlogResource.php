<?php

namespace App\Filament\Resources\Blogs;

use App\Filament\Concerns\ScopedByTeamScopes;
use App\Filament\Resources\Blogs\Pages\CreateBlog;
use App\Filament\Resources\Blogs\Pages\EditBlog;
use App\Filament\Resources\Blogs\Pages\ListBlogs;
use App\Models\Blog;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** News posts of the site's Blog page, per country. Organizers edit their own posts, admins all. */
class BlogResource extends Resource
{
    use ScopedByTeamScopes;

    protected static ?string $model = Blog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|UnitEnum|null $navigationGroup = 'Site content';

    protected static ?string $navigationLabel = 'Blog';

    protected static ?string $modelLabel = 'blog post';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    /** Blog has no team scope: everyone sees the country in the URL, as Nova did. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user')
            ->where('blogs.team_id', auth()->user()?->current_team_id);
    }

    protected static function constrainToTenant(Builder $query, $user): Builder
    {
        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make()
                    ->columnSpan(2)
                    ->schema([
                        TextInput::make('title')->required()->maxLength(255),
                        RichEditor::make('content')
                            ->required()
                            ->toolbarButtons([
                                ['bold', 'italic', 'underline', 'link'],
                                ['h2', 'h3', 'blockquote'],
                                ['bulletList', 'orderedList'],
                                ['undo', 'redo'],
                            ]),
                    ]),
                Section::make('Picture')
                    ->columnSpan(1)
                    ->schema([
                        FileUpload::make('image')
                            ->hiddenLabel()
                            ->image()
                            ->disk('public')
                            ->directory('blog')
                            ->visibility('public')
                            ->maxSize(8192)
                            ->required()
                            ->helperText('Shown above the post and in the list. JPG, PNG or WEBP, up to 8 MB.'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('image')->disk('public')->label('')->imageSize(48),
                TextColumn::make('title')->weight('bold')->searchable(['title', 'content'])->sortable()->wrap(),
                TextColumn::make('user.email')->label('Author')->toggleable(),
                TextColumn::make('created_at')->label('Published')->dateTime('j M Y')->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('No blog posts')
            ->emptyStateDescription('Posts appear on the site\'s Blog page as soon as they are saved.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBlogs::route('/'),
            'create' => CreateBlog::route('/create'),
            'edit' => EditBlog::route('/{record}/edit'),
        ];
    }
}
