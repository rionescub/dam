<?php

namespace App\Models;

use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Team extends Model implements HasName
{
    use HasFactory;

    public function users()
    {
        return $this->belongsToMany(User::class);
    }

    public function contests()
    {
        return $this->hasMany(Contest::class);
    }

    public function sponsors()
    {
        return $this->hasMany(Sponsor::class);
    }

    public function galleries()
    {
        return $this->hasMany(Gallery::class);
    }

    public function blogs()
    {
        return $this->hasMany(Blog::class);
    }

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }

    public function testimonials()
    {
        return $this->hasMany(Testimonials::class);
    }

    /** Shown in the admin's country switcher, e.g. "Romania (ro)". */
    public function getFilamentName(): string
    {
        return "{$this->name} ({$this->link})";
    }
}
