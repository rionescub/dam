<?php

namespace App\Models;

use App\Scopes\CurrentTeam;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Gallery extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'image',
        'contestant',
        'year',
        'team_id',
    ];

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    // protected static function booted()
    // {
    //     static::addGlobalScope(new CurrentTeam);
    // }
}
