<?php

namespace App\Console\Commands;

use App\Models\Contest;
use App\Models\Team;
use App\Services\ContestResultsCalculator;
use Carbon\Carbon;
use Illuminate\Console\Command;

class UpdateContestResults extends Command
{
    protected $signature = 'contest:update-results
                            {--team= : Only process contests of this team (its link, e.g. ro)}
                            {--contest= : Only process this contest ID, regardless of its ceremony date}';

    protected $description = 'Update contest results if the jury date has passed';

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

        if ($this->option('contest') !== null) {
            $query->whereKey($this->option('contest'));
        } else {
            $query->whereDate('ceremony_date', Carbon::today());
        }

        $contests = $query->get();

        if ($contests->isEmpty()) {
            $this->warn('No matching contests found.');

            return self::SUCCESS;
        }

        $calculator = app(ContestResultsCalculator::class);

        foreach ($contests as $contest) {
            $this->line("Processing contest #{$contest->id}: {$contest->name}");

            $calculator->calculate($contest);
        }

        $this->info('Contest results updated successfully.');
    }
}
