<?php

namespace App\Filament\Resources\Contacts;

use App\Filament\Concerns\ScopedByTeamScopes;
use App\Filament\Resources\Contacts\Pages\ManageContacts;
use App\Models\Contact;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Messages sent with the site's contact form (they are also emailed to the country's admins). */
class ContactResource extends Resource
{
    use ScopedByTeamScopes;

    protected static ?string $model = Contact::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Messages';

    protected static ?string $modelLabel = 'message';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'subject';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('email')->email()->required()->maxLength(255),
                TextInput::make('subject')->required()->maxLength(255)->columnSpanFull(),
                Textarea::make('comments')->label('Message')->required()->rows(6)->columnSpanFull(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('name'),
                TextEntry::make('email')->copyable(),
                TextEntry::make('subject')->columnSpanFull()->weight('bold'),
                TextEntry::make('comments')->label('Message')->columnSpanFull()->extraAttributes(['style' => 'white-space:pre-line']),
                TextEntry::make('created_at')->label('Received')->dateTime('j M Y, H:i'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable(['name', 'email', 'subject'])->sortable()
                    ->description(fn (Contact $record) => $record->email),
                TextColumn::make('subject')->limit(50)->wrap()
                    ->description(fn (Contact $record) => str($record->comments)->limit(90)),
                TextColumn::make('created_at')->label('Received')->since()->sortable()
                    ->tooltip(fn (Contact $record) => $record->created_at?->format('j M Y, H:i')),
            ])
            ->recordActions([
                Action::make('reply')
                    ->label('Reply')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->url(fn (Contact $record) => 'mailto:'.$record->email.'?subject='.rawurlencode('Re: '.$record->subject)),
                ViewAction::make()->label('Read'),
                EditAction::make()->using(function (Contact $record, array $data) {
                    $record->forceFill($data)->save();

                    return $record;
                }),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ])
            ->emptyStateHeading('No messages')
            ->emptyStateDescription('Messages sent with the site\'s contact form show up here.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageContacts::route('/'),
        ];
    }
}
