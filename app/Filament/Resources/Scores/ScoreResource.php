<?php

namespace App\Filament\Resources\Scores;

use App\Filament\Concerns\ScopedByTeamScopes;
use App\Filament\Resources\Scores\Pages\ManageScores;
use App\Filament\Resources\Works\WorkResource;
use App\Models\Contest;
use App\Models\Score;
use App\Models\User;
use App\Scopes\CurrentTeam;
use App\Support\ContestLabel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Every judge's scores of this country's contests, to follow and correct judging. */
class ScoreResource extends Resource
{
    use ScopedByTeamScopes;

    protected static ?string $model = Score::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = 'Contest';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['user', 'work' => fn ($q) => $q->with([
            'contest' => fn ($c) => $c->withoutGlobalScope(CurrentTeam::class),
        ])]);

        return $user?->is_super_admin() ? static::constrainToTenant($query, $user) : $query;
    }

    protected static function constrainToTenant(Builder $query, $user): Builder
    {
        return $query->whereHas('work.contest', fn ($c) => $c->withoutGlobalScope(CurrentTeam::class)->where('team_id', $user->current_team_id));
    }

    public static function form(Schema $schema): Schema
    {
        $criterion = fn (string $name, string $label) => TextInput::make($name)
            ->label($label)->numeric()->integer()->minValue(0)->maxValue(10)->required()
            ->helperText('0 = not scored, 1–10.');

        return $schema
            ->columns(3)
            ->components([
                $criterion('creativity_score', 'Creativity'),
                $criterion('link_score', 'Link to the theme'),
                $criterion('aesthetic_score', 'Aesthetics'),
                Toggle::make('is_finalized')->label('Finalized')->columnSpanFull()
                    ->helperText('A finalized score can no longer be changed by the judge.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('user.email')->label('Judge')->searchable()
                    ->description(fn (Score $record) => trim(($record->user->first_name ?? '').' '.($record->user->last_name ?? '')) ?: null),
                TextColumn::make('work.name')->label('Work')->limit(40)
                    ->url(fn (Score $record) => $record->work ? WorkResource::getUrl('view', ['record' => $record->work]) : null),
                TextColumn::make('work.contest.name')->label('Contest')->toggleable(),
                TextColumn::make('creativity_score')->label('Creativity')->alignEnd(),
                TextColumn::make('link_score')->label('Link')->alignEnd(),
                TextColumn::make('aesthetic_score')->label('Aesthetics')->alignEnd(),
                TextColumn::make('total_score')->label('Total')->weight('bold')->alignEnd()->sortable(),
                IconColumn::make('is_finalized')->label('Finalized')->boolean(),
                TextColumn::make('updated_at')->label('Last change')->dateTime('j M Y, H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('contest')
                    ->options(fn () => Contest::query()
                        ->when(auth()->user()?->is_super_admin(), fn ($q) => $q->where('team_id', auth()->user()->current_team_id))
                        ->orderByDesc('start_date')->get()->mapWithKeys(fn ($c) => [$c->id => ContestLabel::of($c)])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $id) => $q->whereHas('work', fn ($w) => $w->where('contest_id', $id)))),
                SelectFilter::make('judge')
                    ->options(fn () => User::query()->where('role', 'judge')->where('current_team_id', auth()->user()?->current_team_id)
                        ->orderBy('email')->pluck('email', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $id) => $q->where('user_id', $id))),
                TernaryFilter::make('is_finalized')->label('Finalized'),
            ])
            ->recordActions([
                Action::make('reopen')
                    ->label('Reopen')
                    ->icon(Heroicon::OutlinedLockOpen)
                    ->visible(fn (Score $record) => $record->is_finalized && auth()->user()->can('update', $record))
                    ->requiresConfirmation()
                    ->modalDescription('The judge can change this score again and finalize it once more.')
                    ->action(function (Score $record) {
                        $record->forceFill(['is_finalized' => false])->save();
                        Notification::make()->title('Score reopened')->success()->send();
                    }),
                EditAction::make()->using(function (Score $record, array $data) {
                    $record->forceFill($data)->save();

                    return $record;
                }),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('No scores')
            ->emptyStateDescription('Scores appear as judges score works on the site.');
    }

    public static function canCreate(): bool
    {
        return false; // judges score on the site
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageScores::route('/'),
        ];
    }
}
