<?php

namespace App\Support;

use App\Models\Contest;
use App\Models\Score;
use App\Models\Work;
use App\Models\WorkDetails;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The numbers and the checklist on a contest's page in the admin. Counts are
 * taken without the team scopes: the page itself is only reachable for the
 * contest's own country (policies + scoped route binding).
 */
class ContestOverview
{
    public function __construct(public readonly Contest $contest) {}

    protected function works(): Builder
    {
        return Work::withoutGlobalScopes()->whereNull('deleted_at')->where('contest_id', $this->contest->id);
    }

    public function workCount(): int
    {
        return $this->works()->count();
    }

    public function participantCount(): int
    {
        return $this->works()->distinct()->count('user_id');
    }

    /** @return Collection<string, int> "Image" => 120, … */
    public function worksByCategory(): Collection
    {
        return WorkDetails::withoutGlobalScopes()
            ->whereIn('work_id', $this->works()->select('id'))
            ->select('type', DB::raw('count(*) as total'))
            ->groupBy('type')
            ->orderBy('type')
            ->pluck('total', 'type')
            ->mapWithKeys(fn ($total, $type) => [WorkLabels::category($type) ?? 'No category' => (int) $total]);
    }

    /** Works with the same participant and title as another work of this contest (#48). */
    public function possibleDuplicateCount(): int
    {
        return $this->works()
            ->whereExists(fn ($other) => $other->selectRaw('1')->from('works as other')
                ->whereColumn('other.user_id', 'works.user_id')
                ->whereColumn('other.contest_id', 'works.contest_id')
                ->whereColumn('other.id', '!=', 'works.id')
                ->whereNull('other.deleted_at')
                ->whereRaw('LOWER(TRIM(other.name)) = LOWER(TRIM(works.name))'))
            ->count();
    }

    /** Videos that won't play on the site or are too long (6b). */
    public function videoProblemCount(): int
    {
        return $this->works()->whereNotNull('video_status')->whereNotIn('video_status', ['ok', 'unverified'])->count();
    }

    protected function scores(): Builder
    {
        return Score::withoutGlobalScopes()->whereNull('deleted_at')->whereIn('work_id', $this->works()->select('id'));
    }

    public function scoreCount(): int
    {
        return $this->scores()->count();
    }

    public function unfinalizedScoreCount(): int
    {
        return $this->scores()->where('is_finalized', false)->count();
    }

    public function judgeCount(): int
    {
        return $this->contest->users()->where('role', 'judge')->count();
    }

    public function sponsorCount(): int
    {
        return $this->contest->sponsors()->count();
    }

    /**
     * What should be in place before and during the contest.
     *
     * @return array<int, array{label: string, ok: bool, hint: string}>
     */
    public function checklist(): array
    {
        $c = $this->contest;
        $datesInOrder = $c->start_date && $c->end_date && $c->jury_date && $c->ceremony_date
            && $c->start_date->lt($c->end_date) && $c->end_date->lte($c->jury_date) && $c->jury_date->lte($c->ceremony_date);
        $judges = $this->judgeCount();
        $sponsors = $this->sponsorCount();

        return [
            ['label' => 'Dates in order', 'ok' => $datesInOrder,
                'hint' => $datesInOrder ? 'Opens, closes, judging, ceremony.' : 'Submissions open < close ≤ judging opens ≤ ceremony. Edit the contest to fix.'],
            ['label' => 'Judges assigned', 'ok' => $judges > 0,
                'hint' => $judges > 0 ? "{$judges} judge(s)." : 'Add judges in the Judges tab below.'],
            ['label' => 'Sponsors', 'ok' => $sponsors > 0, 'optional' => true,
                'hint' => $sponsors > 0 ? "{$sponsors} sponsor(s), shown on the diplomas." : 'Optional: add sponsors in the Sponsors tab below.'],
            ['label' => 'Description and rules', 'ok' => filled($c->description) && filled($c->rules),
                'hint' => 'Shown to participants on the site.'],
        ];
    }
}
