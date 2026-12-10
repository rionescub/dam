<?php

namespace App\Filament\Resources\Works\Tables;

use App\Filament\Actions\Works\DownloadWorksZipBulkAction;
use App\Filament\Actions\Works\ExportWorksExcelBulkAction;
use App\Filament\Resources\Works\WorkResource;
use App\Models\Contest;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Scopes\CurrentTeam;
use App\Scopes\WorkVisibleToTeam;
use App\Support\ContestLabel;
use App\Support\WorkLabels;
use App\Support\WorkQueries;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WorksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Work $record) => WorkResource::getUrl('view', ['record' => $record]))
            ->striped()
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('')
                    ->state(fn (Work $record) => WorkLabels::thumbnailUrl($record))
                    ->imageSize(48)
                    ->extraImgAttributes(['loading' => 'lazy', 'style' => 'object-fit:cover;border-radius:6px']),

                TextColumn::make('name')
                    ->label('Title')
                    ->weight('bold')
                    ->wrap()
                    ->limit(60)
                    ->description(fn (Work $record) => $record->details?->full_name)
                    ->sortable()
                    // One search box for the work, the participant's details and account (#44)
                    ->searchable(query: fn (Builder $query, string $search) => WorkQueries::search($query, $search)),

                TextColumn::make('user.email')
                    ->label('Email')
                    ->url(fn (Work $record) => $record->user?->email ? 'mailto:'.$record->user->email : null)
                    ->copyable()
                    ->toggleable(),

                TextColumn::make('details.type')
                    ->label('Category')
                    ->formatStateUsing(fn (?string $state) => WorkLabels::category($state))
                    ->badge()
                    ->color('gray'),

                TextColumn::make('details.age_group')->label('Age group'),

                TextColumn::make('video_status')
                    ->label('Video')
                    ->formatStateUsing(fn (?string $state) => WorkLabels::videoStatuses()[$state] ?? $state)
                    ->badge()
                    ->color(fn (?string $state) => WorkLabels::videoColor($state))
                    ->tooltip(fn (Work $record) => $record->video_url)
                    ->toggleable(),

                TextColumn::make('total_score')->label('Score')->numeric()->sortable()->alignEnd(),
                TextColumn::make('rank')->sortable()->alignEnd(),
                TextColumn::make('award_rank')->label('Award')->sortable()->alignEnd()->placeholder('—'),

                TextColumn::make('contest.name')
                    ->label('Contest')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('sent_from')
                    ->label('Sent from')
                    ->state(fn (Work $record) => $record->sourceWork
                        ? ($record->sourceWork->contest->name ?? 'Unknown contest').' (work #'.$record->sourceWork->id.')'
                        : null)
                    ->visible(fn () => WorkResource::listsInternationalCopies())
                    ->placeholder('—'),

                TextColumn::make('created_at')->label('Sent')->dateTime('j M Y, H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                // Default: the latest contest, so past years never mix in (#9, #12, #18)
                SelectFilter::make('contest')
                    ->label('Contest')
                    ->options(fn () => self::contests()->mapWithKeys(fn (Contest $c) => [$c->id => ContestLabel::of($c)])->all())
                    // The newest contest with works (a contest that just opened has none yet)
                    ->default(fn () => self::contests()->first(fn (Contest $c) => $c->works()->exists())?->id
                        ?? self::contests()->first()?->id)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $id) => $q->where('works.contest_id', $id))),

                SelectFilter::make('year')
                    ->label('Contest year')
                    ->options(fn () => self::contests()->pluck('start_date')->filter()
                        ->map(fn ($d) => (string) $d->year)->unique()->sortDesc()->mapWithKeys(fn ($y) => [$y => $y])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn ($q, $year) => $q->whereHas('contest', fn ($c) => $c->withoutGlobalScope(CurrentTeam::class)->whereYear('start_date', $year)))),

                self::detailFilter('type', 'Category', fn ($v) => WorkLabels::category($v)),
                self::detailFilter('age_group', 'Age group'),
                self::detailFilter('country', 'Country'),

                SelectFilter::make('award')
                    ->options([
                        '1' => '1st place (award rank 1)',
                        '2' => '2nd place (award rank 2)',
                        '3' => '3rd place (award rank 3)',
                        'any' => 'Any award (1–3)',
                        'top3' => 'Top 3 by score (rank 1–3)',
                        'none' => 'No award',
                    ])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $v) => WorkQueries::award($q, $v))),

                SelectFilter::make('scoring')
                    ->options([
                        'none' => 'Not scored yet',
                        'open' => 'Scored, not all finalized',
                        'finalized' => 'All scores finalized',
                    ])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $v) => WorkQueries::scoring($q, $v))),

                SelectFilter::make('duplicates')
                    ->label('Possible duplicates')
                    ->options([
                        'title' => 'Same participant, contest and title',
                        'participant' => 'Same participant and contest (any title)',
                    ])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $v) => WorkQueries::possibleDuplicates($q, $v))),

                SelectFilter::make('video')
                    ->options([
                        'problems' => 'Video problems (won\'t play or too long)',
                        'unverified' => 'Not verified',
                        'ok' => 'Plays',
                    ])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $v) => WorkQueries::video($q, $v))),

                SelectFilter::make('sent_from')
                    ->label('Sent from')
                    ->options(fn () => self::sentFromOptions())
                    ->visible(fn () => WorkResource::listsInternationalCopies())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $v) => WorkQueries::sentFrom($q, $v))),

                TrashedFilter::make()->visible(fn () => auth()->user()?->is_admin()),
            ])
            ->filtersFormColumns(3)
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ExportWorksExcelBulkAction::make(),
                    DownloadWorksZipBulkAction::make(),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('No works')
            ->emptyStateDescription('No works match these filters. The list starts on the latest contest: pick another contest or year in the filters.');
    }

    /** This country's contests, newest first. */
    protected static function contests()
    {
        return Contest::query()
            // Superadmins skip the team scope: the country in the URL
            ->when(auth()->user()?->is_super_admin(), fn ($q) => $q->where('team_id', auth()->user()->current_team_id))
            ->orderByDesc('start_date')->orderByDesc('id')
            ->get();
    }

    protected static function detailFilter(string $column, string $label, ?\Closure $format = null): SelectFilter
    {
        return SelectFilter::make($column)
            ->label($label)
            ->options(fn () => WorkDetails::query()->whereNotNull($column)->where($column, '!=', '')
                ->distinct()->orderBy($column)->pluck($column)
                ->mapWithKeys(fn ($v) => [$v => $format ? $format($v) : $v])->all())
            ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                fn ($q, $v) => $q->whereHas('details', fn ($d) => $d->where($column, $v))));
    }

    protected static function sentFromOptions(): array
    {
        $works = fn () => Work::withoutGlobalScope(WorkVisibleToTeam::class)->withTrashed();
        $sentWorks = $works()->whereIn('id', $works()->whereNotNull('source_work_id')->select('source_work_id'));

        return Contest::withoutGlobalScope(CurrentTeam::class)
            ->whereIn('id', $sentWorks->select('contest_id'))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Contest $c) => [$c->id => ContestLabel::of($c)])
            ->all();
    }
}
