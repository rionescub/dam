<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ContactApiController;
use App\Mail\ContactMail;
use App\Models\Contact;
use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Concerns\FakesVideoHosts;
use Tests\TestCase;

/**
 * A visitor who sends the contact form or an artwork must not be told it
 * failed when it was saved, and repeated clicks must not store the same
 * message again (production: 11 identical messages in 3 seconds).
 */
class ContactAndSubmissionResilienceTest extends TestCase
{
    use FakesVideoHosts, RefreshDatabase;

    protected Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePlayableYoutube();

        config(['app.env' => 'local']); // no reCAPTCHA call
        $this->team = Team::factory()->create(['link' => 'rs']);
    }

    protected function message(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Nemanja', 'email' => 'visitor@example.com', 'subject' => 'Problem sending my work',
            'comments' => 'When I click Send nothing happens.', 'recaptcha' => 'token', 'team' => 'rs',
        ], $overrides);
    }

    protected function contacts(): int
    {
        return Contact::withoutGlobalScopes()->count();
    }

    public function test_repeated_clicks_store_and_mail_the_message_once(): void
    {
        Mail::fake();

        foreach (range(1, 4) as $click) {
            $this->postJson('/api/contact', $this->message())->assertCreated();
        }

        $this->assertSame(1, $this->contacts());
        Mail::assertSent(ContactMail::class, 1);
    }

    public function test_a_different_message_or_a_later_one_is_stored(): void
    {
        Mail::fake();

        $this->postJson('/api/contact', $this->message())->assertCreated();
        $this->postJson('/api/contact', $this->message(['comments' => 'Another question.']))->assertCreated();
        $this->travel(ContactApiController::REPEAT_WINDOW_MINUTES + 1)->minutes();
        $this->postJson('/api/contact', $this->message())->assertCreated();

        $this->assertSame(3, $this->contacts());
    }

    public function test_a_mail_failure_still_reports_the_message_as_sent(): void
    {
        Mail::shouldReceive('to->send')->andThrow(new RuntimeException('SMTP down'));

        $this->postJson('/api/contact', $this->message())->assertCreated();

        $this->assertSame(1, $this->contacts());
    }

    public function test_the_contact_form_is_rate_limited(): void
    {
        Mail::fake();

        foreach (range(1, 5) as $i) {
            $this->postJson('/api/contact', $this->message(['comments' => "Message {$i}"]))->assertCreated();
        }

        $this->postJson('/api/contact', $this->message(['comments' => 'Message 6']))->assertTooManyRequests();
    }

    public function test_a_mail_failure_still_reports_an_artwork_as_submitted(): void
    {
        Mail::shouldReceive('to->send')->andThrow(new RuntimeException('SMTP down'));
        $this->travelTo(Carbon::parse('2026-10-13 18:49:00'));

        $participant = User::factory()->create(['role' => 'contestant', 'current_team_id' => $this->team->id]);
        $contest = Contest::factory()->create([
            'team_id' => $this->team->id, 'start_date' => '2026-09-01', 'end_date' => '2026-10-20',
            'jury_date' => '2026-10-25', 'ceremony_date' => '2026-11-07',
        ]);

        $this->actingAs($participant)->postJson('/api/works', [
            'title' => 'Dunav', 'description' => 'Moj rad', 'contest_id' => $contest->id,
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'age_group' => '12-18',
            'full_name' => 'Nemanja', 'type' => 'video', 'city' => 'Novi Sad', 'year' => '7',
        ])->assertCreated();

        $this->assertSame(1, Work::withoutGlobalScopes()->count());
    }
}
