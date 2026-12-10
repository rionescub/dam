<?php

namespace App\Filament\Concerns;

use App\Models\Team;
use Filament\Forms\Components\Select;

/**
 * "Country" on content forms: superadmins may move a record to another
 * country, everyone else saves to the country in the URL (as Nova did).
 */
class TeamField
{
    public static function make(): Select
    {
        return Select::make('team_id')
            ->label('Country')
            ->options(fn () => Team::query()->orderBy('name')->pluck('name', 'id'))
            ->default(fn () => auth()->user()?->current_team_id)
            ->required()
            ->native(false)
            ->visible(fn () => auth()->user()?->is_super_admin());
    }

    /** Fills team_id for users who don't see the field. */
    public static function fill(array $data): array
    {
        if (! auth()->user()?->is_super_admin() || empty($data['team_id'])) {
            $data['team_id'] = auth()->user()->current_team_id;
        }

        return $data;
    }
}
