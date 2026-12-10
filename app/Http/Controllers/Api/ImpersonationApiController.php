<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Impersonation;
use Illuminate\Http\Request;

class ImpersonationApiController extends Controller
{
    public function __construct(protected Impersonation $impersonation) {}

    /** Trade the one-time code from the admin for a read-only token as that user. */
    public function start(Request $request)
    {
        $request->validate(['code' => 'required|string']);

        $result = $this->impersonation->exchange($request->code, $request->ip());

        if (! $result) {
            return response()->json(['message' => 'This link has expired. In the admin, open Users and choose View site as this user again.'], 403);
        }

        $user = $result['user'];

        return response()->json([
            'user' => [
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'role' => $user->role,
                'current_team_id' => $user->current_team_id,
                'impersonated_by' => self::admin($result['admin']),
            ],
            'token' => $result['token'],
        ]);
    }

    /** End impersonating: only this token is removed, not the user's own logins. */
    public function stop(Request $request)
    {
        $token = $request->user()->currentAccessToken();

        if (! $this->impersonation->isImpersonating($token)) {
            return response()->json(['message' => 'Not viewing as another user.'], 422);
        }

        $this->impersonation->stop($token, $request->ip());

        return response()->json(['message' => 'Stopped viewing as this user.']);
    }

    public static function admin($admin): array
    {
        return ['first_name' => $admin->first_name, 'last_name' => $admin->last_name];
    }
}
