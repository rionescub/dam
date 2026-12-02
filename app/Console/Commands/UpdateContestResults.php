<?php

namespace App\Console\Commands;

use App\Models\Contest;
use App\Models\Team;
use App\Services\ContestResultsCalculator;
use Illuminate\Console\Command;

class UpdateContestResults extends Command
{
    protected $signature = 'contest:update-results
                            {--team= : Only process contests of this team (its link, e.g. ro)}
                            {--contest= : Only process this contest ID, regardless of its ceremony date}';

    protected $description = 'Rank the contests whose judging has just closed (ceremony date and time passed) and create their diplomas';

    /** How far back a closed contest is still picked up, e.g. after the server was down. */
    protected const LOOKBACK_DAYS = 2;

    public function __construct()
    {
        parent::__construct();
    }

    public function handle()
    {
        $query = Contest::query();

        if ($this->option('team') !== null) {
            $team = Team::where('link', $this->option('team'))->first();

            if (! $team) {
                $this->error("Team '{$this->option('team')}' not found.");

                return self::FAILURE;
            }

            $query->where('team_id', $team->id);
        }

        $calculator = app(ContestResultsCalculator::class);

        if ($this->option('contest') !== null) {
            $contests = $query->whereKey($this->option('contest'))->get();
        } else {
            // Judging closed (exact ceremony time, or the end of a date-only
            // ceremony day), not ranked since, and winners not sent on yet.
            $contests = $query
                ->whereBetween('ceremony_date', [now()->subDays(self::LOOKBACK_DAYS)->startOfDay(), now()])
                ->get()
                ->filter(fn (Contest $contest) => $contest->judgingClosesAt()->lte(now())
                    && ($contest->results_calculated_at === null || $contest->results_calculated_at->lt($contest->judgingClosesAt()))
                    && ! $calculator->hasSentWorks($contest));
        }

        if ($contests->isEmpty()) {
            $this->warn('No matching contests found.');

            return self::SUCCESS;
        }

        foreach ($contests as $contest) {
            $this->line("Processing contest #{$contest->id}: {$contest->name}");

            $calculator->calculate($contest);
        }

        $this->info('Contest results updated successfully.');
    }
}
