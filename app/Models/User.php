<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasDefaultTenant;
use Filament\Models\Contracts\HasName;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser, HasDefaultTenant, HasName, HasTenants
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'role',
        'further_communications',
        'email_verified_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        // Proves the email address: sent only in the confirmation email
        'email_verification_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'auth_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'date_of_birth' => 'date',
        ];
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    // add the relationships
    public function contests()
    {
        return $this->belongsToMany(Contest::class);
    }

    public function createdContests()
    {
        return $this->hasMany(Contest::class, 'user_id');
    }

    public function works()
    {
        return $this->hasMany(Work::class);
    }

    public function scores()
    {
        return $this->hasMany(Score::class);
    }

    public function diplomas()
    {
        return $this->hasMany(Diploma::class);
    }

    public function teams()
    {
        return $this->belongsToMany(Team::class);
    }

    public function currentTeam()
    {
        return $this->belongsTo(Team::class, 'current_team_id');
    }

    /**
     * The link in the confirmation email. Always the real front end
     * (FRONTEND_URL): a site named by the request would receive the token.
     */
    public function emailVerificationUrl(): string
    {
        $link = $this->currentTeam?->link ?? 'en';

        return rtrim(config('app.frontend_url'), '/')."/{$link}/verify-email?"
            .http_build_query(['token' => $this->email_verification_token], '', '&', PHP_QUERY_RFC3986);
    }

    public function is_super_admin()
    {
        return $this->role == 'superadmin';
    }

    public function is_admin()
    {
        return $this->role == 'admin' || $this->role == 'superadmin';
    }

    /**
     * Only judges can score works.
     */
    public function canScore(): bool
    {
        return $this->role === 'judge';
    }

    /**
     * Admins see exactly what judges see on the rate page, without scoring.
     */
    public function seesJudgeView(): bool
    {
        return $this->role === 'judge' || $this->is_admin();
    }

    public function is_organizer()
    {
        return $this->role == 'organizer' || $this->role == 'admin' || $this->role == 'superadmin';
    }

    /**
     * The Filament admin (/admin) has the same rule as Nova's viewNova gate:
     * organizers, admins and superadmins.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_organizer();
    }

    public function getFilamentName(): string
    {
        return trim($this->first_name.' '.$this->last_name) ?: $this->email;
    }

    /**
     * Countries the user can switch to in the admin: every country for
     * superadmins, otherwise their current team plus the teams they belong to.
     */
    public function getTenants(Panel $panel): Collection
    {
        if ($this->is_super_admin()) {
            return Team::query()->orderBy('name')->get();
        }

        return Team::query()
            ->where('id', $this->current_team_id)
            ->orWhereIn('id', $this->teams()->select('teams.id'))
            ->orderBy('name')
            ->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $this->getTenants(Filament::getCurrentOrDefaultPanel())->contains('id', $tenant->getKey());
    }

    public function getDefaultTenant(Panel $panel): ?Model
    {
        return $this->currentTeam ?? $this->getTenants($panel)->first();
    }
}
