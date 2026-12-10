<?php

namespace App\Filament\Resources\Works\Schemas;

use App\Models\Contest;
use App\Models\User;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class WorkForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Artwork')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('Title')->required()->maxLength(255),
                        TextInput::make('title_en')->label('English title')->required()->maxLength(255),
                        Textarea::make('description')->rows(3),
                        Textarea::make('description_en')->label('English description')->required()->rows(3),

                        FileUpload::make('file_path')
                            ->label('Image or PDF')
                            ->disk('public')
                            ->directory(fn (Get $get) => 'works/'.($get('contest_id') ?: 'admin'))
                            ->visibility('public')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                            ->maxSize(16384)
                            ->image()
                            ->imagePreviewHeight('200')
                            ->helperText('JPG, PNG, WEBP or PDF, up to 16 MB. A thumbnail is made automatically.')
                            ->columnSpanFull(),

                        TextInput::make('video_url')
                            ->label('Video link')
                            ->url()
                            ->maxLength(2048)
                            ->helperText('YouTube, Vimeo, Google Drive or Dropbox. Checked when saved: the Video badge says whether it plays for everyone.')
                            ->columnSpanFull(),
                    ]),

                Section::make('Contest and results')
                    ->columnSpan(1)
                    ->schema([
                        Select::make('contest_id')
                            ->label('Contest')
                            ->options(fn () => Contest::query()
                                ->when(auth()->user()?->is_super_admin(), fn ($q) => $q->where('team_id', auth()->user()->current_team_id))
                                ->orderByDesc('start_date')->pluck('name', 'id'))
                            ->required()
                            ->searchable(),

                        Select::make('user_id')
                            ->label('Participant account')
                            ->required()
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search) => User::query()
                                ->where('current_team_id', auth()->user()->current_team_id)
                                ->where(fn ($q) => $q->where('email', 'like', "%{$search}%")
                                    ->orWhere('first_name', 'like', "%{$search}%")
                                    ->orWhere('last_name', 'like', "%{$search}%"))
                                ->limit(50)->pluck('email', 'id'))
                            ->getOptionLabelUsing(fn ($value) => User::find($value)?->email),

                        TextInput::make('award_rank')
                            ->label('Award rank')
                            ->numeric()->integer()->minValue(1)
                            ->helperText('1st, 2nd, 3rd place prize. Rank and score are calculated from the judges\' scores.'),

                        Toggle::make('view_on_front')
                            ->label('Show on the site\'s results page'),
                    ]),

                // Work Details, edited with the work (#42)
                Section::make('Participant')
                    ->relationship('details')
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('full_name')->label('Full name')->required()->maxLength(191),
                        Select::make('type')->label('Category')->required()->native(false)
                            ->options(['img' => 'Image', 'video' => 'Video', 'artwork' => 'Artwork']),
                        Select::make('age_group')->label('Age group')->required()->native(false)
                            ->options(['6-11' => '6–11', '12-18' => '12–18']),
                        TextInput::make('year')->label('School year')->maxLength(191),
                        TextInput::make('school')->maxLength(191),
                        TextInput::make('mentor')->label('Teacher / mentor')->maxLength(191),
                        TextInput::make('school_address')->label('School address')->maxLength(191),
                        TextInput::make('school_director')->label('School director')->maxLength(191),
                        TextInput::make('phone')->tel()->maxLength(191),
                        TextInput::make('city')->required()->maxLength(191),
                        TextInput::make('county')->maxLength(191),
                        TextInput::make('country')->maxLength(191),
                    ]),
            ]);
    }
}
