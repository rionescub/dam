<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetMail;
use App\Mail\UserConfirmationMail;
use App\Models\Team;
use App\Models\User;
use App\Services\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class UserApiController extends Controller
{
    // Login method
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $team = Team::where('link', $request->link)->first();

        if (! $team) {
            return response()->json(['error' => 'Team not found'], 404);
        }

        if (! Auth::attempt($credentials)) {
            $errorMessage = DB::table('nova_settings')
                ->where('team_id', $team->id)
                ->where('key', 'login_wrong_credentials_message')
                ->value('value');

            return response()->json(['error' => $errorMessage], 401);
        }

        if (Auth::user()->email_verified_at === null) {
            $verifyMessage = DB::table('nova_settings')
                ->where('team_id', $team->id)
                ->where('key', 'login_verify_email_message')
                ->value('value');

            return response()->json(['error' => $verifyMessage], 401);
        }

        if (Auth::user()->current_team_id != $team->id) {
            $errorMessage = DB::table('nova_settings')
                ->where('team_id', $team->id)
                ->where('key', 'login_wrong_credentials_message')
                ->value('value');

            return response()->json(['error' => $errorMessage], 401);
        }

        $user = Auth::user();
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'user' => [
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'role' => $user->role,
                'current_team_id' => $user->current_team_id,
            ],
            'token' => $token,
        ]);
    }

    // Logout method
    public function logout(Request $request)
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($token && app(Impersonation::class)->isImpersonating($token)) {
            // An admin leaving a user's view must not log the user out everywhere
            app(Impersonation::class)->stop($token, $request->ip());
        } elseif ($user) {
            $user->tokens()->delete(); // Ensure all tokens are cleared
        }

        return response()->json(['message' => 'Logged out'], 200);
    }

    // Fetch authenticated user data
    public function user(Request $request)
    {
        $team = Team::where('link', $request->query('team'))->first();

        if (! $team || $request->user()->current_team_id != $team->id) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        $user = $request->user()->load('currentTeam');
        $admin = app(Impersonation::class)->impersonatorOf($user->currentAccessToken());

        return response()->json(array_merge($user->toArray(), [
            'impersonated_by' => $admin ? ImpersonationApiController::admin($admin) : null,
        ]));
    }

    // View user profile
    public function viewUser()
    {
        $team = Team::where('link', request('team'))->first();
        $user = Auth::user();
        if ($user->current_team_id !== $team->id) {
            return response()->json(['error' => 'User not found'], 404);
        }

        return response()->json($user);
    }

    // Update user profile
    public function updateUser(Request $request)
    {
        $user = Auth::user();

        // Validate the input
        $validator = Validator::make($request->all(), [
            'first_name' => 'sometimes|string|max:255',
            'last_name' => 'sometimes|string|max:255',
            'email' => 'sometimes|string|email|max:255|unique:users,email,'.$user->id,
            'password' => 'sometimes|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()], 422);
        }

        // Update the user fields
        // Never the team: roles are global and the team scopes follow current_team_id
        $user->update($request->only(['first_name', 'last_name', 'email']));

        // Check if password needs to be updated
        if ($request->filled('password')) {
            $user->password = Hash::make($request->password);
            $user->save();
        }

        return response()->json(['message' => 'User updated successfully', 'user' => $user]);
    }

    // Delete user profile
    public function deleteUser()
    {
        $user = Auth::user();
        $user->delete();

        return response()->json(['message' => 'User deleted successfully']);
    }

    // Register new user
    public function register(Request $request)
    {
        // Validate the input
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|same:confirm_password',
            // Not checked while reCAPTCHA is off (see below); older front ends still send it
            'recaptcha' => 'nullable|string',
            'confirm_password' => 'required|string|min:8',
            'team_slug' => 'required|exists:teams,link',
            'further_communications' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()], 422);
        }

        // Verify reCAPTCHA if environment is not local
        // if (env('APP_ENV') !== 'local') {
        //     $recaptchaResponse = $request->input('recaptcha');
        //     $recaptchaSecret = env('RECAPTCHA_SECRET_KEY');
        //     $response = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
        //         'secret' => $recaptchaSecret,
        //         'response' => $recaptchaResponse,
        //     ]);

        //     if (!$response->json('success')) {
        //         return response()->json(['error' => 'reCAPTCHA verification failed'], 422);
        //     }
        // }
        $current_team = Team::where('link', $request->team_slug)->first();
        // Create user with default role as contestant and email verification token
        $user = User::create([
            'first_name' => $request->input('first_name'),
            'last_name' => $request->input('last_name'),
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'contestant',
            'further_communications' => $request->input('further_communications', false),
        ]);

        $user->save();

        // Add the user to the specified team
        $user->teams()->attach($current_team->id);

        $user->current_team_id = $current_team->id;
        $user->email_verification_token = Str::random(32);
        // Auto-activate on registration (temporary, while mail delivery is unreliable)
        $user->email_verified_at = now();
        $user->save();

        // Generate the verification URL
        $verificationUrl = url($request->site_url.'/verify-email?token='.$user->email_verification_token);

        // Send the confirmation email; don't fail registration if mail delivery fails
        try {
            Mail::to($user->email)->send(new UserConfirmationMail($user, $verificationUrl));
        } catch (\Throwable $e) {
            report($e);
        }

        // Generate an authentication token
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    // Verify user email
    public function verifyEmail(Request $request)
    {
        $user = User::where('email_verification_token', $request->token)->first();

        if (! $user) {
            return response()->json(['error' => 'Invalid verification token'], 400);
        }

        // Accounts are already active on registration, so the link only confirms the
        // address. Keep the token so the link stays valid if it is opened again.
        if ($user->email_verified_at === null) {
            $user->email_verified_at = now();
            $user->save();
        }

        return response()->json(['message' => 'Email successfully verified'], 200);
    }

    // Set user notifications
    public function setNotifications(Request $request)
    {
        $user = Auth::user();

        // Add logic for handling notifications settings
        $user->notifications_enabled = $request->input('notifications_enabled', false);

        $user->save();

        return response()->json(['message' => 'Notification settings updated']);
    }

    // Send reset link email
    public function sendResetLinkEmail(Request $request)
    {
        // Validate the email
        $request->validate([
            'email' => 'required|email|exists:users,email',
        ]);
        // Find the user
        $user = User::where('email', $request->email)->first();
        $team_id = $user->current_team_id;
        $team_slug = Team::where('id', $team_id)->first()->link;
        // Generate the password reset token
        $token = Password::createToken($user);

        // Create the reset URL
        // Always the real front end: taking Origin/Referer from the request let anyone
        // have a valid reset token emailed in a link to their own site.
        $resetUrl = rtrim(config('app.frontend_url'), '/')."/{$team_slug}/reset-password?"
            .http_build_query(['token' => $token, 'email' => $user->email], '', '&', PHP_QUERY_RFC3986);

        // Send the reset email
        Mail::to($user->email)->send(new PasswordResetMail($user, $resetUrl));

        return response()->json(['message' => 'Password reset link sent successfully.'], 200);
    }

    // Handle password reset submission
    public function resetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return response()->json(['message' => 'Password reset successfully']);
        }

        return response()->json(['error' => __($status)], 400);
    }
}
