<?php

namespace App\Console\Commands\Concerns;

use App\Models\Contest;
use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;

/**
 * --team=<link> and --contest=<id> for contest commands: --team limits the
 * run to one country, --contest picks one contest whatever its dates.
 */
trait FiltersContestsByOptions
{
    /**
     * The contests to process: one contest with --contest, else those matching
     * $byDate (e.g. ending today), limited to --team. Null if --team is unknown.
     */
    protected function contestsFromOptions(callable $byDate): ?Builder
    {
        $query = Contest::query();

        if (($link = $this->option('team')) !== null) {
            $team = Team::where('link', $link)->first();

            if (! $team) {
                $this->error("Team '{$link}' not found.");

                return null;
            }

            $query->where('team_id', $team->id);
        }

        return $this->option('contest') !== null
            ? $query->whereKey($this->option('contest'))
            : $byDate($query);
    }
}
