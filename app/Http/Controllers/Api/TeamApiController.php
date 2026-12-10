<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contest;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeamApiController extends Controller
{
    public function show($link)
    {
        $team = Team::where('link', $link)->first();

        if (! $team) {
            return response()->json(['error' => 'Team not found'], 404);
        }

        return response()->json($team);
    }

    /**
     * Where the country's contest stands, for the banner on its home page:
     * open (until when), closed (judging starts when), judging (results
     * when), upcoming (opens when), results (out) or none. Public: only the
     * contest's name and dates.
     */
    public function contestStatus(string $link): JsonResponse
    {
        $team = Team::where('link', $link)->first();

        if (! $team) {
            return response()->json(['error' => 'Team not found'], 404);
        }

        $contests = Contest::withoutGlobalScopes()
            ->where('team_id', $team->id)
            ->whereNotNull('start_date')
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();
        $now = now();

        $status = fn (string $state, ?Contest $contest = null, $at = null) => response()->json([
            'state' => $state,
            'contest' => $contest ? ['id' => $contest->id, 'name' => $contest->name] : null,
            'at' => $at?->toIso8601String(),
        ]);

        if ($open = $contests->first(fn (Contest $contest) => $contest->isSubmissionOpen($now))) {
            return $status('open', $open, $open->submissionsCloseAt());
        }

        if ($judging = $contests->first(fn (Contest $contest) => $contest->isJudgingOpen($now))) {
            return $status('judging', $judging, $judging->judgingClosesAt());
        }

        // Submissions over, judging not started yet
        $waiting = $contests->first(fn (Contest $contest) => $contest->submissionsCloseAt()?->lt($now) && $contest->jury_date?->gt($now));
        if ($waiting) {
            return $status('closed', $waiting, $waiting->jury_date);
        }

        if ($next = $contests->first(fn (Contest $contest) => $contest->start_date->gt($now))) {
            return $status('upcoming', $next, $next->start_date);
        }

        // The latest contest whose results were made in the last year
        $ranked = $contests
            ->filter(fn (Contest $contest) => $contest->results_calculated_at?->gt($now->copy()->subYear()))
            ->sortByDesc('results_calculated_at')
            ->first();
        if ($ranked) {
            return $status('results', $ranked, $ranked->judgingClosesAt());
        }

        return $status('none');
    }

    public function getContent(Request $request, $link, $page)
    {
        $team = Team::where('link', $link)->first();

        if (! $team) {
            return response()->json(['error' => 'Team not found'], 404);
        }

        $content = \DB::table('nova_settings')
            ->where('team_id', $team->id)
            ->where('group', $page)
            ->get()
            ->keyBy('key');

        return response()->json($content);
    }
}
