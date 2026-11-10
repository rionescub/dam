<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Lets admins see dam-fe exactly as another user sees it, read-only.
 *
 * Nova issues a one-time code (never a token in a URL); dam-fe trades it for
 * a short-lived Sanctum token named after the admin. Requests other than GET
 * with that token are refused (ImpersonationIsReadOnly middleware).
 */
class Impersonation
{
    public const CODE_TTL_SECONDS = 60;

    public const TOKEN_TTL_HOURS = 2;

    protected const TOKEN_PREFIX = 'impersonation:';

    public function canImpersonate(User $admin, User $target): bool
    {
        if (! $admin->is_admin() || $admin->is($target) || $target->is_super_admin()) {
            return false;
        }

        if ($admin->is_super_admin()) {
            return true;
        }

        // Admins only view non-admin users of their own team
        return ! $target->is_admin()
            && (int) $target->current_team_id === (int) $admin->current_team_id;
    }

    public function issueCode(User $admin, User $target): string
    {
        $code = Str::random(64);

        Cache::put($this->cacheKey($code), [
            'admin_id' => $admin->id,
            'target_id' => $target->id,
        ], self::CODE_TTL_SECONDS);

        return $code;
    }

    /**
     * Trade a one-time code for a token as the target user, or null if the
     * code is unknown, used or expired, or the admin may no longer do it.
     *
     * @return array{user: User, admin: User, token: string}|null
     */
    public function exchange(string $code, ?string $ip = null): ?array
    {
        $entry = Cache::pull($this->cacheKey($code));

        if (! $entry) {
            return null;
        }

        $admin = User::find($entry['admin_id']);
        $target = User::find($entry['target_id']);

        if (! $admin || ! $target || ! $this->canImpersonate($admin, $target)) {
            return null;
        }

        $token = $target->createToken(
            self::TOKEN_PREFIX.$admin->id,
            ['*'],
            now()->addHours(self::TOKEN_TTL_HOURS)
        )->plainTextToken;

        Log::info('Impersonation started', [
            'admin_id' => $admin->id,
            'admin_email' => $admin->email,
            'user_id' => $target->id,
            'user_email' => $target->email,
            'ip' => $ip,
        ]);

        return ['user' => $target, 'admin' => $admin, 'token' => $token];
    }

    /** The admin behind an impersonation token, or null for a normal login. */
    public function impersonatorOf($token): ?User
    {
        if (! $token instanceof PersonalAccessToken || ! str_starts_with($token->name, self::TOKEN_PREFIX)) {
            return null;
        }

        return User::find((int) Str::after($token->name, self::TOKEN_PREFIX));
    }

    public function isImpersonating($token): bool
    {
        return $token instanceof PersonalAccessToken && str_starts_with($token->name, self::TOKEN_PREFIX);
    }

    public function stop(PersonalAccessToken $token, ?string $ip = null): void
    {
        Log::info('Impersonation stopped', [
            'admin_id' => $this->impersonatorOf($token)?->id,
            'user_id' => $token->tokenable_id,
            'ip' => $ip,
        ]);

        $token->delete();
    }

    protected function cacheKey(string $code): string
    {
        return 'impersonation-code:'.hash('sha256', $code);
    }
}
