<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContestApiController extends Controller
{
    /**
     * Get all contests belonging to the team of the logged-in user.
     *
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        // Get the contests for the current team (scope automatically applies)
        $contests = Contest::all();

        return response()->json($contests);
    }

    /**
     * Get a specific contest belonging to the user's team.
     *
     * @param  int  $id
     * @return JsonResponse
     */
    public function show(Request $request, $id)
    {
        // Find the contest by ID, scope ensures it's for the user's team
        $contest = Contest::findOrFail($id);

        return response()->json($contest);
    }

    public function getContest(Request $request)
    {
        $user = $request->user();
        $teamId = $user->current_team_id;
        // 404 when no contest takes submissions today; dam-fe then shows "no contest".
        $contest = Contest::where('team_id', $teamId)
            ->submissionOpen()
            ->orderBy('start_date')
            ->orderBy('id')
            ->firstOrFail();

        return response()->json($contest);
    }
}
