<?php

namespace App\Filament\Resources\Works\Schemas;

use App\Filament\Resources\Contests\ContestResource;
use App\Models\Work;
use App\Services\VideoLinks\VideoCheck;
use App\Support\WorkLabels;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;

class WorkInfolist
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
                        ImageEntry::make('image')
                            ->hiddenLabel()
                            ->state(fn (Work $record) => WorkLabels::thumbnailUrl($record))
                            ->url(fn (Work $record) => $record->file_path ? Storage::disk('public')->url($record->file_path) : null, true)
                            ->imageHeight(320)
                            ->visible(fn (Work $record) => WorkLabels::thumbnailUrl($record) !== null)
                            ->columnSpanFull(),
                        TextEntry::make('file_path')
                            ->label('File')
                            ->state(fn (Work $record) => $record->file_path ? basename($record->file_path) : null)
                            ->url(fn (Work $record) => $record->file_path ? Storage::disk('public')->url($record->file_path) : null, true)
                            ->visible(fn (Work $record) => $record->file_path && WorkLabels::thumbnailUrl($record) === null),
                        TextEntry::make('name')->label('Title')->weight('bold'),
                        TextEntry::make('title_en')->label('English title')->placeholder('—'),
                        TextEntry::make('description')->placeholder('—'),
                        TextEntry::make('description_en')->label('English description')->placeholder('—'),
                        TextEntry::make('video_url')
                            ->label('Video')
                            ->url(fn (?string $state) => $state, true)
                            ->placeholder('—')
                            ->visible(fn (Work $record) => filled($record->video_url)),
                        TextEntry::make('video_status')
                            ->label('Plays on the site?')
                            ->formatStateUsing(fn (?string $state) => WorkLabels::videoStatuses()[$state] ?? $state)
                            ->badge()
                            ->color(fn (?string $state) => WorkLabels::videoColor($state))
                            ->helperText(fn (Work $record) => collect([
                                $record->video_duration !== null ? 'Length '.VideoCheck::clock($record->video_duration) : null,
                                $record->video_checked_at ? 'checked '.$record->video_checked_at->diffForHumans() : null,
                                $record->video_status && ! in_array($record->video_status, VideoCheck::ACCEPTED, true)
                                    ? (new VideoCheck($record->video_status, null, $record->video_duration, $record->contest?->maxVideoSeconds()))->message() : null,
                            ])->filter()->implode(' · '))
                            ->visible(fn (Work $record) => filled($record->video_url)),
                    ]),

                Section::make('Results')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('contest.name')
                            ->label('Contest')
                            ->url(fn (Work $record) => $record->contest && (int) $record->contest->team_id === (int) auth()->user()?->current_team_id
                                ? ContestResource::getUrl('view', ['record' => $record->contest]) : null),
                        TextEntry::make('total_score')->label('Score')->placeholder('Not scored'),
                        TextEntry::make('rank')->placeholder('—'),
                        TextEntry::make('award_rank')->label('Award rank')->placeholder('—'),
                        TextEntry::make('view_on_front')->label('On the results page')
                            ->formatStateUsing(fn ($state) => $state ? 'Yes' : 'No'),
                        TextEntry::make('sent_from')
                            ->label('Sent from')
                            ->state(fn (Work $record) => $record->sourceWork
                                ? ($record->sourceWork->contest->name ?? 'Unknown contest').' (work #'.$record->sourceWork->id.')' : null)
                            ->visible(fn (Work $record) => $record->source_work_id !== null),
                        TextEntry::make('created_at')->label('Sent on')->dateTime('j M Y, H:i'),
                    ]),

                Section::make('Participant')
                    ->columnSpanFull()
                    ->columns(4)
                    ->schema([
                        TextEntry::make('details.full_name')->label('Full name')->weight('bold')->placeholder('—'),
                        TextEntry::make('user.email')->label('Email')->copyable()
                            ->url(fn (Work $record) => $record->user?->email ? 'mailto:'.$record->user->email : null),
                        TextEntry::make('details.phone')->label('Phone')->placeholder('—'),
                        TextEntry::make('details.type')->label('Category')->formatStateUsing(fn ($state) => WorkLabels::category($state))->placeholder('—'),
                        TextEntry::make('details.age_group')->label('Age group')->placeholder('—'),
                        TextEntry::make('details.year')->label('School year')->placeholder('—'),
                        TextEntry::make('details.school')->label('School')->placeholder('—'),
                        TextEntry::make('details.mentor')->label('Teacher / mentor')->placeholder('—'),
                        TextEntry::make('details.school_address')->label('School address')->placeholder('—'),
                        TextEntry::make('details.school_director')->label('School director')->placeholder('—'),
                        TextEntry::make('details.city')->label('City')->placeholder('—'),
                        TextEntry::make('details.county')->label('County')->placeholder('—'),
                        TextEntry::make('details.country')->label('Country')->placeholder('—'),
                    ]),
            ]);
    }
}
