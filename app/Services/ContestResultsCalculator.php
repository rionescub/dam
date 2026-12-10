<?php

namespace App\Services;

use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Score;
use App\Models\Work;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ranks a contest's works and gives each one a diploma: what
 * contest:update-results does on the ceremony day, and the Nova action
 * "Recalculate results" does on demand.
 *
 * Team scopes are dropped on purpose: callers check who may run it.
 */
class ContestResultsCalculator
{
    /** Sum each work's scores, rank every (type, age group), create diplomas. */
    public function calculate(Contest $contest): int
    {
        return DB::transaction(function () use ($contest) {
            $works = $this->works($contest)->with('details')->get();

            foreach ($works as $work) {
                // Unscored works get 3 (decided 11-10, #13)
                $work->total_score = Score::withoutGlobalScopes()
                    ->where('work_id', $work->id)
                    ->whereNull('deleted_at')
                    ->sum('total_score') ?: 3;
                $work->save();
            }

            $groups = $works->groupBy([
                fn ($work) => $work->details?->type ?? 'undefined',
                fn ($work) => $work->details?->age_group ?? 'undefined',
            ]);

            foreach ($groups as $type => $byAgeGroup) {
                foreach ($byAgeGroup as $ageGroup => $groupedWorks) {
                    $this->rank($contest, $groupedWorks, $type, $ageGroup);
                }
            }

            foreach ($works as $work) {
                // One diploma per work: keyed on the work, so editing the
                // contest description updates it instead of adding another.
                Diploma::withoutGlobalScopes()->updateOrCreate(
                    ['contest_id' => $contest->id, 'work_id' => $work->id],
                    ['user_id' => $work->user_id, 'description' => $contest->description]
                );
            }

            // Saved without events or the team scope: callers may run for any team
            Contest::withoutGlobalScopes()->whereKey($contest->id)->update(['results_calculated_at' => now()]);
            $contest->results_calculated_at = now();

            return $works->count();
        });
    }

    /** Admins can recalculate once judging is over, until winners are sent on. */
    public function canRecalculate(Contest $contest): bool
    {
        return $this->recalculateBlockedReason($contest) === null;
    }

    /** Why results can't be recalculated now, in plain words (null when they can). */
    public function recalculateBlockedReason(Contest $contest): ?string
    {
        return match (true) {
            $contest->ceremony_date === null => 'Set the ceremony date first.',
            $contest->ceremony_date->copy()->startOfDay()->gt(now()) => 'Available from the ceremony day ('.$contest->ceremony_date->format('j M Y').').',
            ! $this->hasScores($contest) => 'No scores yet: the judges haven\'t scored any work.',
            $this->hasSentWorks($contest) => 'Winners were already sent to the international contest, so the ranks can no longer change.',
            default => null,
        };
    }

    public function hasScores(Contest $contest): bool
    {
        return Score::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereIn('work_id', $this->works($contest)->select('id'))
            ->exists();
    }

    /**
     * Whether works of this contest were cloned into the international contest.
     * Recalculating then could change rank 1 and leave the old winners there.
     */
    public function hasSentWorks(Contest $contest): bool
    {
        return Work::withoutGlobalScopes()
            ->whereIn('source_work_id', Work::withoutGlobalScopes()->where('contest_id', $contest->id)->select('id'))
            ->exists();
    }

    public function unfinalizedScoreCount(Contest $contest): int
    {
        return Score::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('is_finalized', false)
            ->whereIn('work_id', $this->works($contest)->select('id'))
            ->count();
    }

    protected function works(Contest $contest)
    {
        return Work::withoutGlobalScopes()
            ->where('contest_id', $contest->id)
            ->whereNull('deleted_at');
    }

    /** Equal scores share a rank and the next one skips ahead (30, 30, 20 → 1, 1, 3). */
    protected function rank(Contest $contest, $works, string $type, string $ageGroup): void
    {
        Log::info('Ranking group', [
            'contest_id' => $contest->id,
            'type' => $type,
            'age_group' => $ageGroup,
            'works_count' => $works->count(),
            'work_ids' => $works->pluck('id'),
            'scores' => $works->pluck('total_score', 'id'),
        ]);

        $previousScore = null;
        $previousRank = 0;

        foreach ($works->sortByDesc('total_score')->values() as $index => $work) {
            $work->rank = $work->total_score === $previousScore ? $previousRank : $index + 1;
            $previousScore = $work->total_score;
            $previousRank = $work->rank;
            $work->save();

            Log::info('Assigned rank', [
                'work_id' => $work->id,
                'rank' => $work->rank,
                'total_score' => $work->total_score,
                'type' => $type,
                'age_group' => $ageGroup,
            ]);
        }
    }
}
