<?php

namespace App\Filament\Resources\Contests\Schemas;

use App\Filament\Resources\Works\WorkResource;
use App\Models\Contest;
use App\Support\ContestOverview;
use App\Support\ContestStage;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * The contest page: where the contest is, what happens next, what is
 * missing, and the numbers that matter (PLAN-2027.md 2.3).
 */
class ContestInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $overview = fn (Contest $record) => new ContestOverview($record);

        return $schema
            ->columns(3)
            ->components([
                Section::make('Where we are')
                    ->columnSpan(2)
                    ->columns(4)
                    ->schema([
                        TextEntry::make('stage')
                            ->label('Status')
                            ->state(fn (Contest $record) => ContestStage::of($record)->label())
                            ->color(fn (Contest $record) => ContestStage::of($record)->color())
                            ->badge(),

                        TextEntry::make('next_step')
                            ->label('Next')
                            ->state(fn (Contest $record) => ContestStage::of($record)->nextStep($record))
                            ->columnSpan(3),

                        self::date('start_date', 'Submissions open'),
                        self::date('end_date', 'Submissions close', fn (Contest $c) => $c->submissionsCloseAt()),
                        self::date('jury_date', 'Judging opens', fn (Contest $c) => $c->jury_date?->copy()->startOfDay()),
                        self::date('ceremony_date', 'Judging closes', fn (Contest $c) => $c->judgingClosesAt()),
                    ]),

                Section::make('Checklist')
                    ->columnSpan(1)
                    ->schema([
                        // One list: green tick done, red cross to do, grey circle optional
                        TextEntry::make('checklist')
                            ->hiddenLabel()
                            ->state(fn (Contest $record) => self::checklistHtml($overview($record)->checklist()))
                            ->html(),
                    ]),

                Section::make('Works and scores')
                    ->columnSpanFull()
                    ->columns(4)
                    ->schema([
                        TextEntry::make('works_total')
                            ->label('Works')
                            ->state(fn (Contest $record) => $overview($record)->workCount())
                            ->url(fn (Contest $record) => self::worksUrl($record))
                            ->color('primary'),
                        TextEntry::make('participants_total')
                            ->label('Participants')
                            ->state(fn (Contest $record) => $overview($record)->participantCount()),
                        TextEntry::make('categories')
                            ->label('By category')
                            ->state(fn (Contest $record) => $overview($record)->worksByCategory()
                                ->map(fn ($n, $category) => "{$category}: {$n}")->values()->all() ?: ['—'])
                            ->listWithLineBreaks(),
                        TextEntry::make('scores_total')
                            ->label('Scores')
                            ->state(function (Contest $record) use ($overview) {
                                $o = $overview($record);
                                $open = $o->unfinalizedScoreCount();

                                return $o->scoreCount().' given'.($open ? ", {$open} not finalized" : '');
                            }),
                        TextEntry::make('duplicates')
                            ->label('Possible duplicates')
                            ->state(fn (Contest $record) => $overview($record)->possibleDuplicateCount())
                            ->color(fn ($state) => $state > 0 ? 'warning' : 'gray')
                            ->helperText('Same participant and title, sent more than once.'),
                        TextEntry::make('video_problems')
                            ->label('Videos that won\'t play')
                            ->state(fn (Contest $record) => $overview($record)->videoProblemCount())
                            ->color(fn ($state) => $state > 0 ? 'danger' : 'gray')
                            ->helperText('Private, deleted, too long or not a video. Checked every day during judging.'),
                        TextEntry::make('max_video_seconds')
                            ->label('Video limit')
                            ->state(fn (Contest $record) => $record->maxVideoSeconds().' seconds'),
                        TextEntry::make('phase')
                            ->badge()
                            ->formatStateUsing(fn (?string $state) => ucfirst((string) $state)),
                    ]),

                Section::make('Shown on the site')
                    ->columnSpanFull()
                    ->collapsed()
                    ->schema([
                        TextEntry::make('description')->prose(),
                        TextEntry::make('rules')->prose(),
                        TextEntry::make('parentContest.name')->label('Parent contest')->placeholder('—'),
                        TextEntry::make('creator.email')->label('Created by')->placeholder('—'),
                    ]),
            ]);
    }

    protected static function date(string $column, string $label, ?\Closure $closes = null): TextEntry
    {
        $moment = fn (Contest $record) => $closes ? $closes($record) : $record->{$column};

        return TextEntry::make($column)
            ->label($label)
            ->state($moment)
            ->dateTime('j M Y, H:i')
            ->timezone('UTC')
            ->icon(fn (Contest $record) => $moment($record)?->isPast() ? 'heroicon-m-check-circle' : 'heroicon-m-clock')
            ->iconColor(fn (Contest $record) => $moment($record)?->isPast() ? 'success' : 'gray')
            ->helperText('UTC');
    }

    /** The Works list filtered on this contest. */
    public static function worksUrl(Contest $contest): ?string
    {
        $works = WorkResource::class;

        return class_exists($works) ? $works::getUrl('index', ['filters' => ['contest' => ['value' => $contest->id]]]) : null;
    }

    /** @param  list<array{label: string, ok: bool, hint: string, optional?: bool}>  $items */
    public static function checklistHtml(array $items): string
    {
        $rows = array_map(function (array $item) {
            [$mark, $color, $status] = match (true) {
                $item['ok'] => ['✓', '#16a34a', 'Done'],
                $item['optional'] ?? false => ['○', '#9ca3af', 'Optional'],
                default => ['✕', '#dc2626', 'To do'],
            };

            return '<li style="display:flex;gap:.75rem;align-items:flex-start;padding:.5rem 0">'
                .'<span aria-label="'.$status.'" title="'.$status.'" style="flex:none;width:1.5rem;height:1.5rem;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;font-weight:700;color:#fff;background:'.$color.'">'.$mark.'</span>'
                .'<span><strong>'.e($item['label']).'</strong><br><span style="opacity:.7;font-size:.875rem">'.e($item['hint']).'</span></span>'
                .'</li>';
        }, $items);

        return '<ul style="margin:0;padding:0;list-style:none">'.implode('', $rows).'</ul>';
    }
}
