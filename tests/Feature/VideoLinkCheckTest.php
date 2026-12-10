<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Services\VideoLinks\VideoCheck;
use App\Services\VideoLinks\VideoLinkChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schedule;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Video links must play on the site for everyone and keep to the contest's
 * length limit (PLAN-2027.md 6b): private / restricted links, folders and
 * other sites are refused with a message that says how to fix them.
 */
class VideoLinkCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['services.youtube.key' => null, 'services.google.key' => null]);
    }

    protected function check(string $url, ?int $limit = 60): VideoCheck
    {
        return app(VideoLinkChecker::class)->check($url, $limit);
    }

    /** ffprobe's answer for a public file */
    protected function fakeProbe(?float $duration = 42.4, bool $video = true, bool $fails = false): void
    {
        Process::fake([
            '*' => $fails
                ? Process::result(errorOutput: 'Server returned 403', exitCode: 1)
                : Process::result(json_encode([
                    'streams' => [['codec_type' => $video ? 'video' : 'audio']],
                    'format' => ['duration' => (string) $duration],
                ])),
        ]);
    }

    // ---------------------------------------------------------------- YouTube

    public function test_a_public_youtube_video_within_the_limit_is_accepted(): void
    {
        Http::fake([
            'www.youtube.com/oembed*' => Http::response(['title' => 'x']),
            'www.youtube.com/watch*' => Http::response('..."lengthSeconds":"45"...'),
        ]);

        $check = $this->check('https://youtu.be/dQw4w9WgXcQ');

        $this->assertSame(VideoCheck::OK, $check->status);
        $this->assertSame(45, $check->duration);
        $this->assertTrue($check->accepted());
    }

    public function test_a_youtube_video_over_the_limit_is_refused_with_both_lengths(): void
    {
        Http::fake([
            'www.youtube.com/oembed*' => Http::response(['title' => 'x']),
            'www.youtube.com/watch*' => Http::response('"lengthSeconds":"94"'),
        ]);

        $check = $this->check('https://www.youtube.com/shorts/dQw4w9WgXcQ');

        $this->assertSame(VideoCheck::TOO_LONG, $check->status);
        $this->assertStringContainsString('1:34', $check->message());
        $this->assertStringContainsString('1:00', $check->message());
    }

    public function test_a_private_or_embedding_off_youtube_video_is_refused(): void
    {
        Http::fake(['www.youtube.com/oembed*' => Http::response('Unauthorized', 401)]);

        $check = $this->check('https://www.youtube.com/watch?v=dQw4w9WgXcQ');

        $this->assertSame(VideoCheck::PRIVATE, $check->status);
        $this->assertStringContainsString('Allow embedding', $check->message());
    }

    public function test_a_deleted_youtube_video_is_not_found(): void
    {
        Http::fake(['www.youtube.com/oembed*' => Http::response('Not Found', 404)]);

        $this->assertSame(VideoCheck::NOT_FOUND, $this->check('https://www.youtube.com/watch?v=dQw4w9WgXcQ')->status);
    }

    public function test_youtube_without_a_length_on_the_page_is_accepted_as_unverified(): void
    {
        Http::fake([
            'www.youtube.com/oembed*' => Http::response(['title' => 'x']),
            'www.youtube.com/watch*' => Http::response('<html>consent</html>'),
        ]);

        $check = $this->check('https://www.youtube.com/watch?v=dQw4w9WgXcQ');

        $this->assertSame(VideoCheck::UNVERIFIED, $check->status);
        $this->assertTrue($check->accepted());
    }

    public function test_with_an_api_key_youtube_privacy_embedding_and_length_come_from_the_api(): void
    {
        config(['services.youtube.key' => 'test-key']);

        Http::fake(['www.googleapis.com/youtube/v3/videos*' => Http::sequence()
            ->push(['items' => [['status' => ['privacyStatus' => 'unlisted', 'embeddable' => true], 'contentDetails' => ['duration' => 'PT58S']]]])
            ->push(['items' => [['status' => ['privacyStatus' => 'public', 'embeddable' => false], 'contentDetails' => ['duration' => 'PT20S']]]])
            ->push(['items' => []]),
        ]);

        $ok = $this->check('https://youtu.be/aaaaaaaaaaa');
        $this->assertSame([VideoCheck::OK, 58], [$ok->status, $ok->duration]);
        $this->assertSame(VideoCheck::NOT_EMBEDDABLE, $this->check('https://youtu.be/bbbbbbbbbbb')->status);
        $this->assertSame(VideoCheck::PRIVATE, $this->check('https://youtu.be/ccccccccccc')->status);
    }

    // ------------------------------------------------------------------ Vimeo

    public function test_vimeo_answers(): void
    {
        Http::fake(['vimeo.com/api/oembed.json*' => Http::sequence()
            ->push(['duration' => 50])
            ->push('', 403)
            ->push('', 404),
        ]);

        $this->assertSame(VideoCheck::OK, $this->check('https://vimeo.com/111111')->status);
        $this->assertSame(VideoCheck::NOT_EMBEDDABLE, $this->check('https://vimeo.com/222222')->status);
        $this->assertSame(VideoCheck::PRIVATE, $this->check('https://vimeo.com/333333')->status);
    }

    // ----------------------------------------------------------- Google Drive

    public function test_a_drive_file_not_shared_with_anyone_with_the_link_is_refused(): void
    {
        Http::fake(['drive.google.com/file/d/*' => Http::response('', 302, [
            'Location' => 'https://accounts.google.com/ServiceLogin?continue=https://drive.google.com/file/d/x/view',
        ])]);

        $check = $this->check('https://drive.google.com/file/d/1AbCdEfGhIjKlMnOp/view?usp=sharing');

        $this->assertSame(VideoCheck::PRIVATE, $check->status);
        $this->assertStringContainsString('Anyone with the link', $check->message());
    }

    public function test_a_shared_drive_video_is_measured_with_ffprobe(): void
    {
        Http::fake(['drive.google.com/file/d/*' => Http::response('<html>video</html>')]);
        $this->fakeProbe(41.6);

        $check = $this->check('https://drive.google.com/file/d/1AbCdEfGhIjKlMnOp/view');

        $this->assertSame([VideoCheck::OK, 42], [$check->status, $check->duration]);
        Process::assertRan(fn ($process) => str_contains(implode(' ', (array) $process->command), 'drive.usercontent.google.com/download?id=1AbCdEfGhIjKlMnOp'));
    }

    public function test_a_shared_drive_file_that_is_not_a_video_is_refused(): void
    {
        Http::fake(['drive.google.com/file/d/*' => Http::response('<html>pdf</html>')]);
        $this->fakeProbe(video: false);

        $this->assertSame(VideoCheck::NOT_VIDEO, $this->check('https://drive.google.com/file/d/1AbCdEfGhIjKlMnOp/view')->status);
    }

    public function test_a_drive_folder_is_refused_without_asking_google(): void
    {
        Http::fake();

        $check = $this->check('https://drive.google.com/drive/folders/1AbCdEfGhIjKlMnOp');

        $this->assertSame(VideoCheck::FOLDER, $check->status);
        Http::assertNothingSent();
    }

    public function test_with_an_api_key_drive_uses_the_drive_api(): void
    {
        config(['services.google.key' => 'test-key']);
        Http::fake(['www.googleapis.com/drive/v3/files/*' => Http::sequence()
            ->push(['mimeType' => 'video/mp4', 'videoMediaMetadata' => ['durationMillis' => '75000']])
            ->push('', 404),
        ]);

        $this->assertSame(VideoCheck::TOO_LONG, $this->check('https://drive.google.com/file/d/1AAAAAAAAAAAAAA/view')->status);
        $this->assertSame(VideoCheck::PRIVATE, $this->check('https://drive.google.com/file/d/1BBBBBBBBBBBBBB/view')->status);
    }

    // ---------------------------------------------------------------- Dropbox

    public function test_dropbox_file_links(): void
    {
        Http::fake(['dl.dropboxusercontent.com/*' => Http::sequence()
            ->push('x', 206, ['Content-Type' => 'video/mp4'])
            ->push('<html>login</html>', 200, ['Content-Type' => 'text/html'])
            ->push('', 404),
        ]);
        $this->fakeProbe(30);

        $this->assertSame(VideoCheck::OK, $this->check('https://www.dropbox.com/scl/fi/abc123/film.mp4?rlkey=xyz&dl=0')->status);
        $this->assertSame(VideoCheck::PRIVATE, $this->check('https://www.dropbox.com/s/def456/film.mp4?dl=0')->status);
        $this->assertSame(VideoCheck::NOT_FOUND, $this->check('https://www.dropbox.com/s/ghi789/film.mp4')->status);
    }

    public function test_the_dropbox_direct_link_keeps_the_key_and_drops_dl(): void
    {
        $this->assertSame(
            'https://dl.dropboxusercontent.com/scl/fi/abc/film.mp4?rlkey=xyz',
            VideoLinkChecker::dropboxDirect('https://www.dropbox.com/scl/fi/abc/film.mp4?rlkey=xyz&dl=0'),
        );
    }

    public function test_a_dropbox_folder_is_refused(): void
    {
        $this->assertSame(VideoCheck::FOLDER, $this->check('https://www.dropbox.com/scl/fo/abc123/xyz?rlkey=1')->status);
    }

    // ------------------------------------------------------------------ other

    #[DataProvider('otherSites')]
    public function test_links_from_other_sites_are_refused(string $url): void
    {
        $check = $this->check($url);

        $this->assertSame(VideoCheck::UNSUPPORTED, $check->status);
        $this->assertStringContainsString('YouTube, Vimeo, Google Drive or Dropbox', $check->message());
    }

    public static function otherSites(): array
    {
        return [
            'facebook' => ['https://www.facebook.com/watch/?v=123'],
            'tiktok' => ['https://www.tiktok.com/@a/video/1'],
            'onedrive' => ['https://onedrive.live.com/?resid=1'],
            'not a link' => ['my video'],
        ];
    }

    public function test_a_host_that_cannot_be_reached_never_blocks_the_participant(): void
    {
        Http::fake(['vimeo.com/*' => fn () => throw new ConnectionException('timeout')]);

        $check = $this->check('https://vimeo.com/111111');

        $this->assertSame(VideoCheck::UNVERIFIED, $check->status);
        $this->assertTrue($check->accepted());
    }

    // ------------------------------------------------- submission, API, command

    protected function contestOpenForSubmissions(array $attributes = []): array
    {
        Mail::fake();
        $team = Team::factory()->create(['link' => 'ro']);
        $participant = User::factory()->create(['role' => 'contestant', 'current_team_id' => $team->id]);
        $contest = Contest::factory()->create(array_merge([
            'team_id' => $team->id,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(5),
            'jury_date' => now()->addDays(6),
            'ceremony_date' => now()->addDays(10),
        ], $attributes));

        return [$participant, $contest];
    }

    protected function submitVideo(User $participant, Contest $contest, string $url)
    {
        return $this->actingAs($participant)->postJson('/api/works', [
            'title' => 'My river', 'description' => 'Film', 'contest_id' => $contest->id,
            'video_url' => $url, 'age_group' => '10-14', 'full_name' => 'Ana Pop',
            'type' => 'video', 'city' => 'Galati', 'year' => '2026',
        ]);
    }

    public function test_a_private_drive_link_is_refused_on_submission_with_the_fix_under_the_field(): void
    {
        [$participant, $contest] = $this->contestOpenForSubmissions();
        Http::fake(['drive.google.com/*' => Http::response('', 302, ['Location' => 'https://accounts.google.com/x'])]);

        $this->submitVideo($participant, $contest, 'https://drive.google.com/file/d/1AbCdEfGhIjKlMnOp/view')
            ->assertStatus(422)
            ->assertJsonPath('errors.video_url.0', __('video.private_drive'));

        $this->assertSame(0, Work::withoutGlobalScopes()->count());
    }

    public function test_the_contest_limit_applies_and_the_check_is_stored_on_the_work(): void
    {
        [$participant, $contest] = $this->contestOpenForSubmissions();
        $contest->forceFill(['max_video_seconds' => 120])->save();
        Http::fake(['vimeo.com/api/oembed.json*' => Http::response(['duration' => 90])]);

        $this->submitVideo($participant, $contest, 'https://vimeo.com/111111')->assertCreated();

        $work = Work::withoutGlobalScopes()->sole();
        $this->assertSame('ok', $work->video_status);
        $this->assertSame(90, $work->video_duration);
        $this->assertNotNull($work->video_checked_at);
    }

    public function test_the_form_can_check_a_link_before_sending(): void
    {
        [$participant, $contest] = $this->contestOpenForSubmissions();
        Http::fake(['vimeo.com/api/oembed.json*' => Http::response(['duration' => 75])]);

        $this->actingAs($participant)
            ->postJson('/api/video-check', ['url' => 'https://vimeo.com/111111', 'contest_id' => $contest->id])
            ->assertOk()
            ->assertJson(['status' => 'too_long', 'accepted' => false, 'duration' => 75, 'limit' => 60])
            ->assertJsonPath('message', fn ($m) => str_contains($m, '1:15'));
    }

    public function test_the_daily_recheck_flags_videos_made_private_after_submitting(): void
    {
        [$participant, $contest] = $this->contestOpenForSubmissions([
            'end_date' => now()->subDay(), 'jury_date' => now(), 'ceremony_date' => now()->addDays(5),
        ]);
        $work = Work::factory()->create(['contest_id' => $contest->id, 'user_id' => $participant->id, 'video_url' => 'https://vimeo.com/111111']);
        $past = Contest::factory()->create(['team_id' => $contest->team_id, 'end_date' => now()->subYear(), 'ceremony_date' => now()->subYear()->addMonth()]);
        $old = Work::factory()->create(['contest_id' => $past->id, 'user_id' => $participant->id, 'video_url' => 'https://vimeo.com/222222']);

        Http::fake(['vimeo.com/api/oembed.json*' => Http::response('', 404)]);

        $this->artisan('works:check-videos')->assertSuccessful();

        $this->assertSame('private', $work->fresh()->video_status);
        $this->assertNull($old->fresh()->video_status, 'contests no longer being judged are left alone');
    }

    public function test_the_recheck_is_scheduled_daily(): void
    {
        $events = collect(Schedule::events())->filter(fn ($e) => str_contains((string) $e->command, 'works:check-videos'));

        $this->assertCount(1, $events);
        $this->assertSame('0 4 * * *', $events->first()->expression);
    }
}
