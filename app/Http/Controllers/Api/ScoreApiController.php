<?php

namespace App\Http\Controllers\Api;

use App\Models\Work;
use App\Models\Score;
use App\Models\Contest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class ScoreApiController extends Controller
{
    /**
     * Get a list of scores based on the user's role and team.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $teamId = $user->current_team_id;

        if ($user->seesJudgeView()) {
            $contest = Contest::where('team_id', $teamId)
                ->judgingOpen()
                ->first();

            $works = $contest
                ? Work::where('contest_id', $contest->id)->pluck('id')
                : collect([]);

            $scores = Score::whereIn('work_id', $works)
                ->where('user_id', $user->id)
                ->get();
        } else {
            $works = Work::where('user_id', $user->id)
                ->whereHas('contest', function ($q) use ($teamId) {
                    $q->where('team_id', $teamId);
                })
                ->pluck('id');

            $scores = Score::whereIn('work_id', $works)->get();
        }

        return response()->json($scores);
    }

    /**
     * Get the current user's scores for a work.
     *
     * @param  int  $id  Work ID
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Request $request, $id)
    {
        $user = $request->user();
        $teamId = $user->current_team_id;

        $work = Work::whereHas('contest', function ($query) use ($teamId) {
            $query->where('team_id', $teamId);
        })->findOrFail($id);

        // Only the caller's own scores, so a work not scored yet is an empty list.
        $scores = Score::where('work_id', $work->id)
            ->where('user_id', $user->id)
            ->get();

        return response()->json($scores);
    }

    /**
     * Create a new score (judges only).
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $user = $request->user();

        if (! $user->canScore()) {
            return response()->json(['message' => 'Only judges can score works.'], 403);
        }

        $request->validate([
            'work_id' => 'required|exists:works,id',
        ]);

        $request->validate([
            'creativity_score' => 'nullable|numeric|min:0|max:10',
            'link_score' => 'nullable|numeric|min:0|max:10',
            'aesthetic_score' => 'nullable|numeric|min:0|max:10',
        ]);

        $attribute = $request->input('attribute');
        $val = $request->input('score');

        $work = Work::with('contest')->findOrFail($request->work_id);
        if ((int) $work->contest->team_id !== (int) $user->current_team_id) {
            return response()->json(['message' => 'User not allowed to rate works in contest'], 403);
        }

        if (! $work->contest->isJudgingOpen()) {
            return response()->json(['message' => 'Judging is only allowed from the jury date (inclusive) until the ceremony date (inclusive).'], 403);
        }

        $allowed = ['creativity_score', 'link_score', 'aesthetic_score'];

        // Two quick clicks can both find no score and both insert one. The
        // unique index on (work_id, user_id) rejects the second insert, which
        // then retries on the row the first one created.
        for ($attempt = 1; ; $attempt++) {
            $score = $this->judgeScore($work, $user);

            if ($score->exists && $score->is_finalized) {
                return response()->json(['message' => 'Score has already been finalized and cannot be changed.'], 403);
            }

            if ($attribute && in_array($attribute, $allowed)) {
                $score->$attribute = $val;
            }

            try {
                $score->save();
                break;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 2) {
                    throw $e;
                }
            }
        }

        return response()->json(['message' => 'Score created/updated successfully', 'score' => $score], 201);
    }

    /**
     * The judge's score for a work, or a new one with no criteria scored yet.
     * A score an admin soft-deleted comes back as a fresh one, since the
     * unique index allows only one row per judge and work.
     */
    protected function judgeScore(Work $work, $user): Score
    {
        $score = Score::withTrashed()->firstOrNew(['work_id' => $work->id, 'user_id' => $user->id]);

        if (! $score->exists || $score->trashed()) {
            // 0 means "not scored yet" (judges score 1-10), so the criteria
            // the judge hasn't clicked show as empty.
            $score->creativity_score = 0;
            $score->link_score = 0;
            $score->aesthetic_score = 0;
            $score->is_finalized = false;
            $score->deleted_at = null;
        }

        return $score;
    }

    /**
     * Update an existing score by score ID (must belong to same user/work/contest window).
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id  Score ID
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $user = $request->user();

        $request->validate([
            'work_id' => 'required|exists:works,id',
            'score' => 'required|numeric|min:0|max:10',
            'attribute' => 'required|string|in:creativity_score,link_score,aesthetic_score',
        ]);

        $work = Work::with('contest')->findOrFail($request->work_id);
        if ((int) $work->contest->team_id !== (int) $user->current_team_id) {
            return response()->json(['message' => 'User not allowed to rate works in contest'], 403);
        }

        $score = Score::where('id', $id)
            ->where('user_id', $user->id)
            ->where('work_id', $work->id)
            ->firstOrFail();

        if (! $user->canScore()) {
            return response()->json(['message' => 'Only judges can score works.'], 403);
        }

        if ($score->is_finalized) {
            return response()->json(['message' => 'Score has already been finalized and cannot be changed.'], 403);
        }

        if (! $work->contest->isJudgingOpen()) {
            return response()->json(['message' => 'Judging is only allowed from the jury date (inclusive) until the ceremony date (inclusive).'], 403);
        }

        $attribute = $request->attribute;
        $score->$attribute = $request->score;
        $score->save();

        return response()->json(['message' => 'Score updated successfully', 'score' => $score]);
    }

    /**
     * Finalize a score for a work by the current user (work ID).
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id  Work ID
     * @return \Illuminate\Http\JsonResponse
     */
    public function finalize(Request $request, $id)
    {
        $user = $request->user();

        $work = Work::with('contest')->whereHas('contest', function ($q) use ($user) {
            $q->where('team_id', $user->current_team_id);
        })->findOrFail($id);

        if (! $user->canScore()) {
            return response()->json(['message' => 'Only judges can score works.'], 403);
        }

        if (! $work->contest->isJudgingOpen()) {
            return response()->json(['message' => 'Finalization is only allowed between the jury date and ceremony date.'], 403);
        }

        $score = Score::where('work_id', $work->id)
            ->where('user_id', $user->id)
            ->first();

        if ($score?->is_finalized) {
            return response()->json(['message' => 'Score has already been finalized.'], 200);
        }

        // Never lock a score in before all three criteria have been given (1-10).
        if (! $score || ! $score->creativity_score || ! $score->link_score || ! $score->aesthetic_score) {
            return response()->json(['message' => 'Score all three criteria before finalizing.'], 422);
        }

        $score->is_finalized = true;
        $score->save();

        return response()->json(['message' => 'Score finalized successfully', 'score' => $score]);
    }
}
