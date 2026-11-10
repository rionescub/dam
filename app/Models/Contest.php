<?php

namespace App\Models;

use App\Scopes\CurrentTeam;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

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
        ];
    }

    protected static function booted()
    {
        static::addGlobalScope(new CurrentTeam);
    }

    /**
     * Participants can submit works from the start of the start day until the
     * end of the end day, whatever time of day the two dates are stored with.
     */
    public function isSubmissionOpen(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->start_date !== null
            && $this->end_date !== null
            && $at->gte($this->start_date->copy()->startOfDay())
            && $at->lte($this->end_date->copy()->endOfDay());
    }

    /**
     * Contests whose submission window (see isSubmissionOpen) includes now.
     */
    public function scopeSubmissionOpen(Builder $query): Builder
    {
        return $query
            ->where('start_date', '<=', now()->endOfDay())
            ->where('end_date', '>=', now()->startOfDay());
    }

    /**
     * Judges can score from the start of the jury day until the end of the
     * ceremony day, whatever time of day the two dates are stored with.
     */
    public function isJudgingOpen(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->jury_date !== null
            && $this->ceremony_date !== null
            && $at->gte($this->jury_date->copy()->startOfDay())
            && $at->lte($this->ceremony_date->copy()->endOfDay());
    }

    /**
     * Contests whose judging window (see isJudgingOpen) includes now.
     */
    public function scopeJudgingOpen(Builder $query): Builder
    {
        return $query
            ->where('jury_date', '<=', now()->endOfDay())
            ->where('ceremony_date', '>=', now()->startOfDay());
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
