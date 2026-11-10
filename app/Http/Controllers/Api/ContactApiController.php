<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\ContactMail;
use App\Models\Contact;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ContactApiController extends Controller
{
    /** Minutes in which an identical message from the same address isn't stored again. */
    public const REPEAT_WINDOW_MINUTES = 10;

    public function store(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'subject' => 'required|string|max:255',
            'comments' => 'required|string',
            'recaptcha' => 'required|string',
            'team' => 'required|exists:teams,link',
        ]);

        if (config('app.env') !== 'local') {
            $recaptchaResponse = $request->input('recaptcha');
            $recaptchaSecret = config('services.recaptcha.secret');
            $response = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
                'secret' => $recaptchaSecret,
                'response' => $recaptchaResponse,
            ]);

            if (! $response->json('success')) {
                Log::warning('reCAPTCHA verification failed', $response->json() ?? []);

                return response()->json(['error' => 'reCAPTCHA verification failed'], 422);
            }
        }

        $team = Team::where('link', $validated['team'])->first();

        // The same message again within minutes is a repeated click (one visitor
        // sent 11 identical messages in 3 seconds): answer as if sent, once.
        $alreadySent = Contact::withoutGlobalScopes()
            ->where('team_id', $team->id)
            ->where('email', $validated['email'])
            ->where('subject', $validated['subject'])
            ->where('comments', $validated['comments'])
            ->where('created_at', '>=', now()->subMinutes(self::REPEAT_WINDOW_MINUTES))
            ->exists();

        if ($alreadySent) {
            return response()->json(['message' => 'Contact saved and email sent.'], 201);
        }

        $contact = Contact::create(array_merge($validated, [
            'team_id' => $team->id,
        ]));

        $email1 = DB::table('nova_settings')->where('key', 'email_1')->where('team_id', $team->id)->value('value');
        $email2 = DB::table('nova_settings')->where('key', 'email_2')->where('team_id', $team->id)->value('value');

        $recipients = array_filter([$email1, $email2], fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));

        if (empty($recipients)) {
            $recipients = [config('mail.admin_email')];
        }

        // The message is saved: a mail failure must not tell the visitor it wasn't
        // (they would send it again). It is in Nova under Contacts either way.
        try {
            Mail::to($recipients)->send(new ContactMail($contact));
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['message' => 'Contact saved and email sent.'], 201);
    }
}
