<?php

namespace App\Models;

use App\Scopes\WorkVisibleToTeam;
use App\Services\Thumbnails;
use App\Services\VideoLinks\VideoCheck;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Work extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'title_en',
        'description_en',
        'description',
        'image',
        'video_url',
        'file_path',
        'contest_id',
        'user_id',
        'rank',
        'award_rank',
        'view_on_front',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'rank' => 'integer',
        'total_score' => 'float',
        'video_duration' => 'integer',
        'video_checked_at' => 'datetime',
    ];

    /** Stores a video link check's result (status, length, when). */
    public function recordVideoCheck(VideoCheck $check): void
    {
        $this->video_status = $check->status;
        $this->video_duration = $check->duration;
        $this->video_checked_at = now();
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new WorkVisibleToTeam);

        // A new or replaced image gets a new thumbnail (API uploads and Nova edits)
        static::saving(function (Work $work) {
            if ($work->isDirty('file_path')) {
                $work->thumbnail_path = app(Thumbnails::class)->make($work->file_path);
            }
        });

        static::deleting(function ($work) {
            $work->details()->delete();
        });
    }

    public function contest()
    {
        return $this->belongsTo(Contest::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scores()
    {
        return $this->hasMany(Score::class);
    }

    public function details()
    {
        return $this->hasOne(WorkDetails::class);
    }

    /** The national work this one was cloned from by the international send; it belongs to another team. */
    public function sourceWork()
    {
        return $this->belongsTo(Work::class, 'source_work_id')->withoutGlobalScope(WorkVisibleToTeam::class)->withTrashed();
    }
}
