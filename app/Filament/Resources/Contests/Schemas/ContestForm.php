<?php

namespace App\Filament\Resources\Contests\Schemas;

use App\Models\Contest;
use App\Models\Team;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ContestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Contest')
                    ->description('What participants see on the site.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Name')
                            ->placeholder('Danube Art Master 2027')
                            ->helperText('Include the year, so contests of different years are easy to tell apart.')
                            ->required()
                            ->maxLength(255),

                        Select::make('phase')
                            ->options([
                                'local' => 'Local',
                                'national' => 'National',
                                'international' => 'International',
                            ])
                            ->helperText('National contests send their winners to the international contest.')
                            ->required()
                            ->native(false),

                        Textarea::make('description')
                            ->required()
                            ->rows(4)
                            ->columnSpanFull(),

                        Textarea::make('rules')
                            ->required()
                            ->rows(6)
                            ->columnSpanFull(),
                    ]),

                Section::make('Dates')
                    ->description('Times are UTC, not local time (Romania is UTC+2, UTC+3 in summer). A time of 00:00 on the end or ceremony date means the whole day.')
                    ->columns(2)
                    ->schema([
                        DateTimePicker::make('start_date')
                            ->label('Submissions open')
                            ->seconds(false)
                            ->required()
                            // A contest with works can't be re-dated into another year (#12)
                            ->rule(fn (?Contest $record) => function (string $attribute, $value, \Closure $fail) use ($record) {
                                if ($record && ($reason = $record->yearChangeBlockedReason($value))) {
                                    $fail($reason);
                                }
                            }),

                        DateTimePicker::make('end_date')
                            ->label('Submissions close')
                            ->seconds(false)
                            ->required()
                            ->after('start_date')
                            ->helperText('00:00 = until the end of that day.'),

                        DateTimePicker::make('jury_date')
                            ->label('Judging opens')
                            ->seconds(false)
                            ->required()
                            ->after('end_date')
                            ->helperText('Judges can score from the start of this day.'),

                        DateTimePicker::make('ceremony_date')
                            ->label('Judging closes / ceremony')
                            ->seconds(false)
                            ->required()
                            ->after('jury_date')
                            ->helperText('Results are calculated within 15 minutes after this. 00:00 = the end of that day.'),
                    ]),

                Section::make('Submissions')
                    ->columns(2)
                    ->schema([
                        TextInput::make('max_video_seconds')
                            ->label('Video length limit')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(3600)
                            ->suffix('seconds')
                            ->placeholder((string) config('services.video.max_seconds', 60))
                            ->helperText('Empty = '.config('services.video.max_seconds', 60).' seconds. Longer videos are refused when submitted.'),

                        Select::make('parent_contest_id')
                            ->label('Parent contest')
                            ->relationship(
                                'parentContest',
                                'name',
                                fn ($query, ?Contest $record) => $query->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->orderByDesc('start_date'),
                            )
                            ->searchable()
                            ->preload()
                            ->helperText('Optional. Only for local contests that feed a national one.'),
                    ]),

                Section::make('Country')
                    ->description('Moves the contest, with its works, to another country.')
                    ->visible(fn (string $operation) => $operation === 'edit' && auth()->user()?->is_super_admin())
                    ->schema([
                        Select::make('team_id')
                            ->label('Country')
                            ->options(fn () => Team::query()->orderBy('name')->pluck('name', 'id'))
                            ->required()
                            ->native(false),
                    ]),
            ]);
    }
}
