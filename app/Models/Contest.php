<?php

namespace App\Models;

use App\Scopes\CurrentTeam;
use Carbon\CarbonInterface;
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
