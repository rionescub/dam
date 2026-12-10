<?php

namespace App\Support;

use App\Models\Contest;
use App\Services\ContestResultsCalculator;
use Carbon\CarbonInterface;

/**
 * Where a contest is in its year, in the words the admin uses: shown as a
 * badge on the contest list and at the top of the contest page, with what
 * happens next.
 */
enum ContestStage: string
{
    case NotStarted = 'not_started';
    case SubmissionsOpen = 'submissions_open';
    case WaitingForJudging = 'waiting_for_judging';
    case Judging = 'judging';
    case CalculatingResults = 'calculating_results';
    case ResultsReady = 'results_ready';
    case SentToInternational = 'sent';

    public static function of(Contest $contest, ?CarbonInterface $at = null): self
    {
        $at ??= now();

        if ($contest->start_date === null || $contest->start_date->gt($at)) {
            return self::NotStarted;
        }

        if ($contest->isSubmissionOpen($at)) {
            return self::SubmissionsOpen;
        }

        if ($contest->jury_date && $contest->jury_date->copy()->startOfDay()->gt($at)) {
            return self::WaitingForJudging;
        }

        if ($contest->isJudgingOpen($at)) {
            return self::Judging;
        }

        $calculator = app(ContestResultsCalculator::class);

        if ($calculator->hasSentWorks($contest)) {
            return self::SentToInternational;
        }

        return $contest->results_calculated_at ? self::ResultsReady : self::CalculatingResults;
    }

    public function label(): string
    {
        return match ($this) {
            self::NotStarted => 'Not started',
            self::SubmissionsOpen => 'Submissions open',
            self::WaitingForJudging => 'Waiting for judging',
            self::Judging => 'Judging',
            self::CalculatingResults => 'Calculating results',
            self::ResultsReady => 'Results ready',
            self::SentToInternational => 'Sent to international',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::NotStarted => 'gray',
            self::SubmissionsOpen => 'success',
            self::WaitingForJudging => 'warning',
            self::Judging => 'info',
            self::CalculatingResults => 'warning',
            self::ResultsReady => 'primary',
            self::SentToInternational => 'gray',
        };
    }

    /** What happens next, for the top of the contest page. */
    public function nextStep(Contest $contest): string
    {
        $when = fn (?CarbonInterface $date) => $date?->format('j M Y, H:i').' UTC';

        return match ($this) {
            self::NotStarted => 'Submissions open on '.$when($contest->start_date).'. Check the dates, judges and sponsors before then.',
            self::SubmissionsOpen => 'Participants are sending works until '.$when($contest->submissionsCloseAt()).'.',
            self::WaitingForJudging => 'Submissions are closed. Judges can score from '.$when($contest->jury_date?->copy()->startOfDay()).'.',
            self::Judging => 'Judges are scoring until '.$when($contest->judgingClosesAt()).'. Follow their progress below.',
            self::CalculatingResults => 'Judging is over. Results are calculated automatically within 15 minutes, or now with "Recalculate results".',
            self::ResultsReady => 'Results and diplomas are ready. Check the top 3, then send the winners to the international contest.',
            self::SentToInternational => 'The winners were sent to the international contest. Ranks can no longer change.',
        };
    }
}
