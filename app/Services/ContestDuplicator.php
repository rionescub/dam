<?php

namespace App\Services;

use App\Models\Contest;
use App\Scopes\CurrentTeam;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Next year's contest from this one: same settings, judges and sponsors,
 * every date one year later (#12: contests are copied, never re-dated).
 * Used by Nova's and Filament's "Duplicate for new year".
 */
class ContestDuplicator
{
    /** @throws RuntimeException when next year's contest already exists */
    public function duplicate(Contest $contest, ?int $userId = null): Contest
    {
        $name = self::nextYearName($contest);
        $startDate = $contest->start_date->copy()->addYear();

        // Only the team scope goes (the team is matched below); deleted
        // contests stay out, so deleting a wrong copy allows a new one
        $exists = Contest::withoutGlobalScope(CurrentTeam::class)
            ->where('team_id', $contest->team_id)
            ->where('name', $name)
            ->whereYear('start_date', $startDate->year)
            ->exists();

        if ($exists) {
            throw new RuntimeException("\"{$name}\" already exists.");
        }

        return DB::transaction(function () use ($contest, $name, $startDate, $userId) {
            $copy = $contest->replicate(['results_calculated_at']);
            $copy->name = $name;
            $copy->start_date = $startDate;
            $copy->end_date = $contest->end_date->copy()->addYear();
            $copy->jury_date = $contest->jury_date->copy()->addYear();
            $copy->ceremony_date = $contest->ceremony_date->copy()->addYear();
            $copy->user_id = $userId ?? $contest->user_id;
            $copy->save();

            $copy->users()->sync($contest->users()->pluck('users.id'));
            $copy->sponsors()->sync($contest->sponsors()->pluck('sponsors.id'));

            return $copy;
        });
    }

    public static function nextYearName(Contest $contest): string
    {
        $year = $contest->start_date->year;
        $next = $year + 1;

        $renamed = preg_replace('/\b'.$year.'\b/', (string) $next, $contest->name, -1, $count);

        return $count > 0 ? $renamed : trim($contest->name).' '.$next;
    }
}
