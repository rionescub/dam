<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Blog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'image',
        'title',
        'content',
    ];

    protected static function booted(): void
    {
        // A blog belongs to the team it was written for (the API lists them by team)
        static::creating(function (Blog $blog) {
            $blog->team_id ??= auth()->user()?->current_team_id;
        });
    }

    // Relationships
    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
