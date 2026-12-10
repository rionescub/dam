<?php

namespace App\Models;

use App\Scopes\CurrentTeam;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Contest extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'type',
        'phase',
        'parent_contest_id',
        'rules',
        'description',
        'user_id',
        'team_id', // Ensure this is fillable so the correct team can be assigned
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'datetime',
            'end_date' => 'datetime',
            'jury_date' => 'datetime',
            'ceremony_date' => 'datetime',
            'results_calculated_at' => 'datetime',
            'max_video_seconds' => 'integer',
        ];
    }

    /** The longest video allowed, in seconds: the contest's own limit or the default (60). */
    public function maxVideoSeconds(): int
    {
        return $this->max_video_seconds ?: (int) config('services.video.max_seconds', 60);
    }

    protected static function booted()
    {
        static::addGlobalScope(new CurrentTeam);
    }

    /**
     * When a window that ends on $date closes. A date stored at midnight
     * (date only) means the whole day; any other time is exact.
     */
    public static function closesAt(?CarbonInterface $date): ?CarbonInterface
    {
        if ($date === null) {
            return null;
        }

        return $date->format('H:i:s') === '00:00:00' ? $date->copy()->endOfDay() : $date->copy();
    }

    /** When submissions close: the exact end date and time, or the end of the end day. */
    public function submissionsCloseAt(): ?CarbonInterface
    {
        return static::closesAt($this->end_date);
    }

    /** When judging closes and results can be calculated: the exact ceremony time, or the end of the ceremony day. */
    public function judgingClosesAt(): ?CarbonInterface
    {
        return static::closesAt($this->ceremony_date);
    }

    /**
     * Participants can submit works from the start date and time (a date
     * only: the start of that day) until the end date and time (a date-only end date counts the whole day).
     */
    public function isSubmissionOpen(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->start_date !== null
            && $this->end_date !== null
            && $at->gte($this->start_date)
            && $at->lte($this->submissionsCloseAt());
    }

    /**
     * Contests whose submission window (see isSubmissionOpen) includes now.
     */
    public function scopeSubmissionOpen(Builder $query): Builder
    {
        return $query
            ->where('start_date', '<=', now())
            ->where(fn (Builder $query) => static::stillBefore($query, 'end_date'));
    }

    /**
     * Judges can score from the jury date and time (a date only: the start
     * of that day) until the ceremony date and time (a date-only ceremony date counts the whole day).
     */
    public function isJudgingOpen(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->jury_date !== null
            && $this->ceremony_date !== null
            && $at->gte($this->jury_date)
            && $at->lte($this->judgingClosesAt());
    }

    /**
     * Contests whose judging window (see isJudgingOpen) includes now.
     */
    public function scopeJudgingOpen(Builder $query): Builder
    {
        return $query
            ->where('jury_date', '<=', now())
            ->where(fn (Builder $query) => static::stillBefore($query, 'ceremony_date'));
    }

    /** $column hasn't passed: it is later than now, or it is today's date with no time (the whole day). */
    protected static function stillBefore(Builder $query, string $column): Builder
    {
        return $query
            ->where($column, '>=', now())
            ->orWhere($column, today()->format('Y-m-d H:i:s'))
            ->orWhere($column, today()->format('Y-m-d'));
    }

    /**
     * The team's contest that judges work on now. If judging windows overlap,
     * the one with the latest jury date wins, so every endpoint picks the same.
     */
    public static function currentlyJudged(int $teamId): ?self
    {
        return static::where('team_id', $teamId)
            ->judgingOpen()
            ->orderByDesc('jury_date')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Why this contest's start date can't move to the year of $newStartDate,
     * or null if it can. A contest that already has works belongs to its
     * year: re-dating it mixes two years' works (see "Duplicate for new year").
     */
    public function yearChangeBlockedReason($newStartDate): ?string
    {
        if (! $this->exists || $this->start_date === null || blank($newStartDate)) {
            return null;
        }

        $oldYear = $this->start_date->year;
        $newYear = Carbon::parse($newStartDate)->year;

        if ($oldYear === $newYear) {
            return null;
        }

        $works = $this->works()->count();

        if ($works === 0) {
            return null;
        }

        return "This contest already has {$works} works from {$oldYear}. "
            ."Use \"Duplicate for new year\" to create the {$newYear} contest instead of changing this one's dates.";
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function parentContest()
    {
        return $this->belongsTo(Contest::class, 'parent_contest_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function users()
    {
        return $this->belongsToMany(User::class);
    }

    public function works()
    {
        return $this->hasMany(Work::class);
    }

    public function sponsors()
    {
        return $this->belongsToMany(Sponsor::class);
    }
}
