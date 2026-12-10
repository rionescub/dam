<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contest;
use App\Services\VideoLinks\VideoLinkChecker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/video-check: the submission form checks a video link as soon as
 * it is pasted, so the participant can fix it before sending. The same check
 * runs again (from a short cache) when the work is submitted.
 */
class VideoCheckApiController extends Controller
{
    public function __invoke(Request $request, VideoLinkChecker $checker): JsonResponse
    {
        $request->validate([
            'url' => 'required|string|max:2048',
            'contest_id' => 'nullable|integer',
        ]);

        $contest = $request->filled('contest_id')
            ? Contest::withoutGlobalScopes()->find($request->contest_id)
            : null;

        $limit = $contest?->maxVideoSeconds() ?? (int) config('services.video.max_seconds', 60);

        return response()->json($checker->check($request->url, $limit)->toArray());
    }
}
