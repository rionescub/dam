<?php

namespace App\Filament\Resources\Contests\Tables;

use App\Filament\Actions\Contests\DuplicateForNewYearAction;
use App\Filament\Actions\Contests\RecalculateResultsAction;
use App\Filament\Actions\Contests\SendWinnersAction;
use App\Filament\Actions\CsvExportBulkAction;
use App\Filament\Resources\Contests\ContestResource;
use App\Models\Contest;
use App\Support\ContestStage;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('works'))
            ->defaultSort('start_date', 'desc')
            ->recordUrl(fn (Contest $record) => ContestResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (Contest $record) => ucfirst((string) $record->phase)),

                TextColumn::make('stage')
                    ->label('Status')
                    ->state(fn (Contest $record) => ContestStage::of($record)->label())
                    ->color(fn (Contest $record) => ContestStage::of($record)->color())
                    ->badge(),

                TextColumn::make('start_date')->label('Opens')->dateTime('j M Y')->sortable(),
                TextColumn::make('end_date')->label('Closes')->dateTime('j M Y')->sortable(),
                TextColumn::make('jury_date')->label('Judging')->dateTime('j M Y')->sortable()->toggleable(),
                TextColumn::make('ceremony_date')->label('Ceremony')->dateTime('j M Y')->sortable(),

                TextColumn::make('works_count')
                    ->label('Works')
                    ->sortable()
                    ->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('year')
                    ->label('Year')
                    ->options(fn () => Contest::query()->whereNotNull('start_date')->pluck('start_date')
                        ->map(fn ($date) => (string) $date->year)->unique()->sortDesc()
                        ->mapWithKeys(fn ($year) => [$year => $year])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $year) => $q->whereYear('start_date', $year))),

                SelectFilter::make('phase')
                    ->options(['local' => 'Local', 'national' => 'National', 'international' => 'International']),

                TrashedFilter::make()->visible(fn () => auth()->user()?->is_admin()),
            ])
            ->recordActions([
                ViewAction::make()->label('Open'),
                EditAction::make(),
                ActionGroup::make([
                    RecalculateResultsAction::make(),
                    SendWinnersAction::make(),
                    DuplicateForNewYearAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    CsvExportBulkAction::make()->columns([
                        'id', 'name', 'start_date', 'end_date', 'phase', 'type', 'parent_contest_id', 'rules', 'description', 'user_id',
                    ]),
                ]),
            ])
            ->emptyStateHeading('No contests yet')
            ->emptyStateDescription('Create this year\'s contest, or duplicate last year\'s from its menu.');
    }
}
