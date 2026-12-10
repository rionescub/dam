<?php

namespace App\Filament\Resources\Diplomas;

use App\Filament\Concerns\ScopedByTeamScopes;
use App\Filament\Resources\Diplomas\Pages\ManageDiplomas;
use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Work;
use App\Scopes\CurrentTeam;
use App\Support\ContestLabel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Diplomas made by ranking (Recalculate results / contest:update-results), with their PDF. */
class DiplomaResource extends Resource
{
    use ScopedByTeamScopes;

    protected static ?string $model = Diploma::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = 'Contest';

    protected static ?int $navigationSort = 4;

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['user', 'work', 'contest' => fn ($q) => $q->withoutGlobalScope(CurrentTeam::class)]);

        return $user?->is_super_admin() ? static::constrainToTenant($query, $user) : $query;
    }

    protected static function constrainToTenant(Builder $query, $user): Builder
    {
        return $query->whereHas('contest', fn ($c) => $c->withoutGlobalScope(CurrentTeam::class)->where('team_id', $user->current_team_id));
    }

    protected static function contestOptions(): array
    {
        return Contest::query()
            ->when(auth()->user()?->is_super_admin(), fn ($q) => $q->where('team_id', auth()->user()->current_team_id))
            ->orderByDesc('start_date')->get()->mapWithKeys(fn ($c) => [$c->id => ContestLabel::of($c)])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Select::make('contest_id')->label('Contest')->options(fn () => self::contestOptions())->required()->live()->native(false),
                Select::make('work_id')
                    ->label('Work')
                    ->required()
                    ->searchable()
                    ->options(fn ($get) => $get('contest_id')
                        ? Work::query()->where('contest_id', $get('contest_id'))->orderBy('name')->pluck('name', 'id')
                        : [])
                    ->helperText('The diploma goes to the participant who sent this work.'),
                Textarea::make('description')->required()->rows(3)
                    ->helperText('Printed on the diploma.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('user.email')->label('Participant')->searchable(),
                TextColumn::make('work.name')->label('Work')->limit(40)->searchable(),
                TextColumn::make('work.rank')->label('Rank')->alignEnd(),
                TextColumn::make('contest.name')->label('Contest')->toggleable(),
                TextColumn::make('description')->limit(50)->toggleable(),
            ])
            ->filters([
                SelectFilter::make('contest')->options(fn () => self::contestOptions())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $id) => $q->where('contest_id', $id))),
                SelectFilter::make('year')->label('Contest year')
                    ->options(fn () => Contest::query()
                        ->when(auth()->user()?->is_super_admin(), fn ($q) => $q->where('team_id', auth()->user()->current_team_id))
                        ->pluck('start_date')->filter()->map(fn ($d) => (string) $d->year)->unique()->sortDesc()
                        ->mapWithKeys(fn ($y) => [$y => $y])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn ($q, $year) => $q->whereHas('contest', fn ($c) => $c->withoutGlobalScope(CurrentTeam::class)->whereYear('start_date', $year)))),
            ])
            ->recordActions([
                Action::make('download')
                    ->label('PDF')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->url(fn (Diploma $record) => route('diploma.download', $record), true),
                EditAction::make()->mutateDataUsing(function (array $data) {
                    $data['user_id'] = Work::query()->whereKey($data['work_id'])->value('user_id');

                    return $data;
                }),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('No diplomas yet')
            ->emptyStateDescription('Diplomas are made when a contest is ranked, after its ceremony (or with "Recalculate results" on the contest page).');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDiplomas::route('/'),
        ];
    }
}
