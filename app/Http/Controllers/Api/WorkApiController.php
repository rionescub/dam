<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\WorkConfirmationMail;
use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Team;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Services\VideoLinks\VideoCheck;
use App\Services\VideoLinks\VideoLinkChecker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class WorkApiController extends Controller
{
    /**
     * Get a list of works based on the user's role and team.
     *
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        $user = $request->user();

        // The artwork page asks for the whole list (ids for previous / next)
        $perPage = min(max((int) $request->get('per_page', 100), 1), 1000);

        if ($user->seesJudgeView()) {

            $contest = Contest::currentlyJudged($user->current_team_id);

            abort_if($contest === null, 404);

            $works = Work::where('contest_id', $contest->id)
                ->with('details')
                ->with(['scores' => function ($query) use ($user) {
                    $query->where('user_id', $user->id);
                }])
                // A fixed order, so pages don't repeat or skip works
                ->orderBy('id')
                ->paginate($perPage);
        } else {

            $works = Work::where('user_id', $user->id)
                ->with('details')
                ->orderBy('id')
                ->paginate($perPage);
        }

        return response()->json($works);
    }

    public function getFrontWorks(Request $request)
    {
        $team = Team::where('link', $request->link)->first();

        if (! $team) {
            return response()->json(['error' => 'Team not found'], 404);
        }

        // Get all contest IDs for the specified team
        $contestIds = Contest::where('team_id', $team->id)->pluck('id');

        // Fetch works that match any of the contest IDs and are set to show on front
        $works = Work::with(['details', 'contest'])
            ->whereIn('contest_id', $contestIds)
            ->where('view_on_front', 1)
            ->get();

        // Public page: only what the results show. Contact and school details
        // (participants are children), the account and the scores stay out.
        // Grouped by the contest year (start_date), not the participant-entered
        // "Year (or Class)" field on work details.
        return response()->json($works->map(function (Work $work) {
            $year = $work->contest?->start_date?->year;

            return [
                'id' => $work->id,
                'name' => $work->name,
                'title_en' => $work->title_en,
                'description' => $work->description,
                'description_en' => $work->description_en,
                'file_path' => $work->file_path,
                'thumbnail_path' => $work->thumbnail_path,
                'video_url' => $work->video_url,
                'contest_id' => $work->contest_id,
                'rank' => $work->rank,
                'award_rank' => $work->award_rank,
                'year' => $year,
                'details' => $work->details ? [
                    'full_name' => $work->details->full_name,
                    'country' => $work->details->country,
                    'age_group' => $work->details->age_group,
                    'type' => $work->details->type,
                    'year' => $year,
                ] : null,
                'contest' => $work->contest ? ['id' => $work->contest->id, 'name' => $work->contest->name] : null,
            ];
        })->values());
    }

    /**
     * Get artworks for the logged-in user.
     *
     * @return JsonResponse
     */
    public function getUserArtworks(Request $request)
    {
        $user = $request->user();

        // The contest's name, shown under each work on the profile page. The
        // user's own works may sit in another team's contest (international
        // copies), so the team scope does not apply to this name.
        $artworks = Work::where('user_id', $user->id)
            ->with([
                'details',
                'contest' => fn ($query) => $query->withoutGlobalScopes()
                    ->select('id', 'name', 'start_date', 'end_date', 'jury_date', 'ceremony_date', 'results_calculated_at'),
            ])
            ->get();

        $diplomas = Diploma::where('user_id', $user->id)->pluck('work_id')->flip();

        // Where each work stands, in a line under it on the profile page
        $artworks->each(function (Work $work) use ($diplomas) {
            $work->setAttribute('status', $this->workStatus($work, $diplomas->has($work->id)));
            $work->contest?->makeHidden(['start_date', 'end_date', 'jury_date', 'ceremony_date', 'results_calculated_at']);
        });

        return response()->json($artworks);
    }

    /**
     * received (still open: until when), judging (results when), diploma
     * (ready to download), finished (results out, no diploma) or closed.
     *
     * @return array{state: string, at: ?string}
     */
    protected function workStatus(Work $work, bool $hasDiploma): array
    {
        $contest = $work->contest;
        $status = fn (string $state, $at = null) => ['state' => $state, 'at' => $at?->toIso8601String()];

        if ($hasDiploma) {
            return $status('diploma');
        }
        if (! $contest) {
            return $status('closed');
        }
        if ($contest->isSubmissionOpen()) {
            return $status('received', $contest->submissionsCloseAt());
        }
        if ($contest->results_calculated_at) {
            return $status('finished');
        }
        if ($contest->ceremony_date && $contest->judgingClosesAt()?->isFuture()) {
            return $status('judging', $contest->judgingClosesAt());
        }

        return $status('closed');
    }

    /**
     * Show a specific work based on ID and user's team.
     *
     * @param  int  $id
     * @return JsonResponse
     */
    public function show(Request $request, $id)
    {
        $user = $request->user();

        $work = Work::with('details')
            ->findOrFail($id);

        if ($user->role === 'judge') {
            $contests = Contest::where('team_id', $user->current_team_id)
                ->pluck('id');

            if (! in_array($work->contest_id, $contests->toArray())) {
                return response()->json(['message' => 'Unauthorized'], 403);
            }
        } elseif ($user->role !== 'admin' && $work->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json($work);
    }

    /**
     * Create a new work.
     *
     * @return JsonResponse
     */
    public function store(Request $request)
    {

        // Validate request data
        $request->validate([
            'title' => 'required|string|max:255',
            'title_en' => 'nullable|string|max:255',
            'description_en' => 'nullable|string',
            'description' => 'required|string',
            'contest_id' => 'required|exists:contests,id',
            'file' => 'nullable|file|mimes:jpg,jpeg,png,pdf,webp|max:16384',
            // Checked below by VideoLinkChecker: plays for everyone, within the length limit
            'video_url' => 'nullable|string|max:2048',
            'age_group' => 'required|string|max:20',
            'full_name' => 'required|string|max:255',
            'type' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'country' => 'nullable|string|max:255',
            'county' => 'nullable|string|max:255',
            'school' => 'nullable|string|max:255',
            'school_address' => 'nullable|string|max:255',
            'year' => 'required|string|max:20',
            'mentor' => 'nullable|string|max:255',
            'phone' => 'nullable|numeric|digits_between:8,15',
        ]);

        $user = Auth::user();
        $contest = Contest::findOrFail($request->contest_id);

        if (! $contest->isSubmissionOpen()) {
            return response()->json(['message' => 'Submissions are only allowed between the contest start and end dates.'], 403);
        }

        // A repeat of a work sent shortly before (a slow upload sent again, a
        // reload): answer as saved, without a second copy or a second email.
        if ($repeat = $this->recentRepeat($user->id, $contest->id, $request->title, $request->full_name)) {
            return response()->json(['message' => 'Artwork submitted successfully', 'work' => $repeat, 'repeat' => true], 200);
        }

        // A video must play on the site for everyone and keep to the limit
        $videoCheck = $request->filled('video_url')
            ? $this->checkVideo($request->video_url, $contest)
            : null;

        // Save work details in the Work model
        $work = new Work;
        $work->name = $request->title;
        $work->title_en = $request->title_en;
        $work->description = $request->description;
        $work->description_en = $request->description_en;
        $work->contest_id = $request->contest_id;
        $work->user_id = $user->id;

        // Handle file upload
        if ($request->hasFile('file') && $request->file('file')->isValid()) {
            // public disk => dirs 0755, files 0644 (readable by the web server)
            $work->file_path = $request->file('file')->store('works/'.$request->contest_id, 'public');
        }

        // Save the video URL if provided
        if ($videoCheck) {
            $work->video_url = $request->video_url;
            $work->recordVideoCheck($videoCheck);
        }

        $work->save();

        // Save the work details in the WorkDetails model
        $workDetails = new WorkDetails;
        $workDetails->work_id = $work->id;
        $workDetails->full_name = $request->full_name;
        $workDetails->age_group = $request->age_group;
        $workDetails->city = $request->city;
        $workDetails->type = $request->type;
        $workDetails->country = $request->country;
        $workDetails->county = $request->county;
        $workDetails->school = $request->school;
        $workDetails->school_address = $request->school_address;
        $workDetails->year = $request->year;
        $workDetails->mentor = $request->mentor;
        $workDetails->phone = $request->phone;

        $workDetails->save();

        // The work is saved: a mail failure must not report the submission as
        // failed (participants then submit again).
        try {
            Mail::to($user->email)->send(new WorkConfirmationMail($user));
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['message' => 'Artwork submitted successfully', 'work' => $work], 201);
    }

    /** How long an identical submission counts as a repeat of the first one. */
    public const REPEAT_WINDOW_HOURS = 24;

    /**
     * The same participant's work in the same contest with the same title and
     * author name, sent within REPEAT_WINDOW_HOURS, if there is one.
     */
    protected function recentRepeat(int $userId, int $contestId, ?string $title, ?string $fullName): ?Work
    {
        $normalize = fn (?string $value) => mb_strtolower(trim((string) $value));

        return Work::with('details')
            ->where('user_id', $userId)
            ->where('contest_id', $contestId)
            ->where('created_at', '>=', now()->subHours(self::REPEAT_WINDOW_HOURS))
            ->latest('id')
            ->get()
            ->first(fn (Work $work) => $normalize($work->name) === $normalize($title)
                && $normalize($work->details?->full_name) === $normalize($fullName));
    }

    /**
     * Update an existing work.
     *
     * @param  int  $id
     * @return JsonResponse
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'title_en' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'description_en' => 'nullable|string',
            'file' => 'nullable|file|mimes:jpg,jpeg,png,pdf,webp|max:16384',
            // Checked below by VideoLinkChecker: plays for everyone, within the length limit
            'video_url' => 'nullable|string|max:2048',
        ]);

        $user = $request->user();

        $work = Work::where('user_id', $user->id)->findOrFail($id);

        // Only while the contest takes submissions: after that judges score,
        // and winners' works are copied on, as they were sent
        $contest = Contest::withoutGlobalScopes()->find($work->contest_id);

        if (! $contest?->isSubmissionOpen()) {
            return response()->json(['message' => 'Works can only be changed until the contest end date.'], 403);
        }

        $work->name = $request->title;
        $work->description = $request->description;

        if ($request->has('title_en')) {
            $work->title_en = $request->title_en;
        }

        if ($request->has('description_en')) {
            $work->description_en = $request->description_en;
        }

        if ($request->hasFile('file')) {
            $work->file_path = $request->file('file')->store('works/'.$work->contest_id, 'public');
        }

        // Update video URL if provided (checked like on submission)
        if ($request->filled('video_url') && $request->video_url !== $work->video_url) {
            $work->video_url = $request->video_url;
            $work->recordVideoCheck($this->checkVideo($request->video_url, $contest));
        }

        $work->save();

        return response()->json(['message' => 'Work updated successfully', 'work' => $work]);
    }

    /**
     * Delete a work.
     *
     * @param  int  $id
     * @return JsonResponse
     */
    public function destroy(Request $request, $id)
    {
        // Only the participant who submitted it; judges used to be able to delete
        // any work of their team. Admins delete in Nova (WorkPolicy).
        $work = Work::where('user_id', $request->user()->id)->findOrFail($id);

        $work->delete(); // Soft delete

        return response()->json(['message' => 'Work deleted successfully']);
    }

    /**
     * Refuses a video link that won't play on the site for everyone (private,
     * embedding off, a folder, another site) or is longer than the contest's
     * limit, with a message saying how to fix it.
     */
    private function checkVideo(string $url, Contest $contest): VideoCheck
    {
        $check = app(VideoLinkChecker::class)->check($url, $contest->maxVideoSeconds());

        if (! $check->accepted()) {
            throw ValidationException::withMessages(['video_url' => $check->message()]);
        }

        return $check;
    }
}
