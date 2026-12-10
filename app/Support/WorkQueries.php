<?php

namespace App\Support;

use App\Models\Diploma;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Scopes\WorkVisibleToTeam;
use Illuminate\Database\Eloquent\Builder;

/**
 * Searches and filters of the admin's Works list, the same as Nova's
 * (search over the participant's details and account, #44; filters #45,
 * #48, 6b).
 */
class WorkQueries
{
    public static function search(Builder $query, string $search): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';

        return $query->where(function (Builder $q) use ($like, $search) {
            if (ctype_digit($search)) {
                $q->orWhere('works.id', (int) $search);
            }

            foreach (['name', 'title_en', 'description', 'description_en', 'video_url', 'file_path'] as $column) {
                $q->orWhere("works.{$column}", 'like', $like);
            }

            $q->orWhereHas('details', fn (Builder $d) => $d->where(function (Builder $d) use ($like) {
                foreach (['full_name', 'school', 'mentor', 'city', 'county', 'country', 'phone'] as $column) {
                    $d->orWhere($column, 'like', $like);
                }
            }));

            $q->orWhereHas('user', fn (Builder $u) => $u->where(fn (Builder $u) => $u
                ->where('email', 'like', $like)
                ->orWhere('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)));
        });
    }

    public static function award(Builder $query, string $value): Builder
    {
        return match ($value) {
            'any' => $query->whereBetween('award_rank', [1, 3]),
            'top3' => $query->whereBetween('rank', [1, 3])->whereNotNull('total_score'),
            'none' => $query->where(fn ($q) => $q->whereNull('award_rank')->orWhere('award_rank', 0)),
            default => $query->where('award_rank', (int) $value),
        };
    }

    public static function scoring(Builder $query, string $value): Builder
    {
        return match ($value) {
            'none' => $query->whereDoesntHave('scores'),
            'open' => $query->whereHas('scores', fn ($q) => $q->where('is_finalized', false)),
            default => $query->whereHas('scores')->whereDoesntHave('scores', fn ($q) => $q->where('is_finalized', false)),
        };
    }

    /** Same participant and contest (and title, for "title") as another work (#48). */
    public static function possibleDuplicates(Builder $query, string $value): Builder
    {
        return $query->whereExists(function ($other) use ($value) {
            $other->selectRaw('1')
                ->from('works as other')
                ->whereColumn('other.user_id', 'works.user_id')
                ->whereColumn('other.contest_id', 'works.contest_id')
                ->whereColumn('other.id', '!=', 'works.id')
                ->whereNull('other.deleted_at');

            if ($value === 'title') {
                $other->whereRaw('LOWER(TRIM(other.name)) = LOWER(TRIM(works.name))');
            }
        })->reorder()->orderBy('works.user_id')->orderBy('works.name')->orderBy('works.id');
    }

    public static function video(Builder $query, string $value): Builder
    {
        return $value === 'problems'
            ? $query->whereNotNull('video_status')->whereNotIn('video_status', ['ok', 'unverified'])
            : $query->where('video_status', $value);
    }

    /** International copies of works from this contest (#22). */
    public static function sentFrom(Builder $query, int|string $contestId): Builder
    {
        return $query->whereIn('source_work_id', Work::withoutGlobalScope(WorkVisibleToTeam::class)->withTrashed()
            ->where('contest_id', $contestId)->select('id'));
    }

    /** Ranks 1-3 of ranked contests, by contest, category, age group (youngest first), rank (#45). */
    public static function topThree(Builder $query): Builder
    {
        $detail = fn (string $column) => WorkDetails::query()->withoutGlobalScopes()
            ->select($column)->whereColumn('work_details.work_id', 'works.id')->limit(1);

        return $query
            ->whereBetween('works.rank', [1, 3])
            ->whereNotNull('works.total_score')
            // Ranked contests only: every work starts with rank 1 before ranking
            ->whereHas('contest', fn ($contest) => $contest->where(fn ($ranked) => $ranked
                ->whereNotNull('contests.results_calculated_at')
                ->orWhereIn('contests.id', Diploma::query()->withoutGlobalScopes()->select('contest_id'))))
            ->reorder()
            ->orderBy('works.contest_id')
            ->orderBy($detail('type'))
            // "6-11" + 0 is 6, before "12-18" (12), in MySQL and SQLite
            ->orderByRaw('('.$detail('age_group')->toSql().') + 0')
            ->orderBy('works.rank')
            ->orderByDesc('works.total_score');
    }
}
