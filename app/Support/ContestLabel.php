<?php

namespace App\Support;

use App\Models\Contest;

class ContestLabel
{
    /** "Name (2026)", so same-named contests of different years stay apart (#18). */
    public static function of(Contest $contest): string
    {
        $year = $contest->start_date?->year;

        return $year && ! str_contains($contest->name, (string) $year)
            ? "{$contest->name} ({$year})"
            : $contest->name;
    }
}
