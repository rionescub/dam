<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Lists (and with --force removes) extra score rows for the same judge and
 * work, which block the unique index on scores (work_id, user_id).
 *
 * Per (work, judge) it keeps one row: an active one over a soft-deleted one,
 * then a finalized one, then the most recently updated.
 */
class DedupeScores extends Command
{
    protected $signature = 'scores:dedupe {--force : Delete the extra rows instead of only listing them}';

    protected $description = 'Find duplicate scores for the same judge and work, and optionally remove the extras';

    public function handle(): int
    {
        $groups = DB::table('scores')
            ->select('work_id', 'user_id')
            ->groupBy('work_id', 'user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($groups->isEmpty()) {
            $this->info('No duplicate scores.');

            return self::SUCCESS;
        }

        $remove = [];
        $rows = [];

        foreach ($groups as $group) {
            $scores = DB::table('scores')
                ->where('work_id', $group->work_id)
                ->where('user_id', $group->user_id)
                ->get()
                ->sort(fn ($a, $b) => [$a->deleted_at !== null, ! $a->is_finalized, $b->updated_at, $b->id]
                    <=> [$b->deleted_at !== null, ! $b->is_finalized, $a->updated_at, $a->id])
                ->values();

            $keep = $scores->shift();

            foreach ($scores as $extra) {
                $remove[] = $extra->id;
            }

            $rows[] = [
                $group->work_id,
                $group->user_id,
                $this->describe($keep),
                $scores->map(fn ($s) => $this->describe($s))->implode("\n"),
            ];
        }

        $this->table(['Work', 'Judge', 'Keep', 'Remove'], $rows);

        if (! $this->option('force')) {
            $this->warn(count($remove).' extra score row(s) found. Run with --force to delete them.');

            return self::SUCCESS;
        }

        DB::table('scores')->whereIn('id', $remove)->delete();

        $this->info('Deleted '.count($remove).' extra score row(s).');

        return self::SUCCESS;
    }

    protected function describe(object $score): string
    {
        $state = $score->deleted_at !== null ? 'deleted' : ($score->is_finalized ? 'finalized' : 'open');

        return "#{$score->id} {$score->creativity_score}/{$score->link_score}/{$score->aesthetic_score} {$state}, updated {$score->updated_at}";
    }
}
