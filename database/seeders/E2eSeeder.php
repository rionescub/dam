<?php

namespace Database\Seeders;

use App\Models\Blog;
use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Gallery;
use App\Models\Score;
use App\Models\Sponsor;
use App\Models\Team;
use App\Models\Testimonials;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Data for dam-fe's end-to-end tests (npm run e2e), never seeded by default:
 *
 *   php artisan migrate:fresh --seeder=E2eSeeder
 *
 * Dates are relative to today, so one contest is always being judged and
 * another is always open for submissions.
 */
class E2eSeeder extends Seeder
{
    public const PASSWORD = 'e2e-password';

    public function run(): void
    {
        $team = Team::create(['name' => 'Romania', 'link' => 'ro', 'description' => 'E2E team']);

        $organizer = $this->user('organizer@e2e.test', 'organizer', $team, 'Org', 'Anizer');
        $judge = $this->user('judge@e2e.test', 'judge', $team, 'Jana', 'Judge');
        $participant = $this->user('participant@e2e.test', 'contestant', $team, 'Ana', 'Pop');

        $judging = $this->contest($team, $organizer, 'E2E judging', [
            'start_date' => today()->subDays(40), 'end_date' => today()->subDays(10),
            'jury_date' => today()->subDay(), 'ceremony_date' => today()->addDays(10),
        ]);

        $this->contest($team, $organizer, 'E2E submissions', [
            'start_date' => today()->subDay(), 'end_date' => today()->addDays(20),
            'jury_date' => today()->addDays(25), 'ceremony_date' => today()->addDays(35),
        ]);

        $work = new Work;
        $work->forceFill([
            'name' => 'River at dawn',
            'description' => 'A video about the Danube.',
            'video_url' => 'https://www.youtube.com/watch?v=e2e',
            'contest_id' => $judging->id,
            'user_id' => $participant->id,
        ])->save();

        WorkDetails::create([
            'work_id' => $work->id, 'full_name' => 'Ana Pop', 'city' => 'Galati',
            'type' => 'video', 'age_group' => '10-14', 'year' => '5',
        ]);

        $judging->users()->attach($judge);

        $this->user('admin@e2e.test', 'admin', $team, 'Ada', 'Admin');
        $this->user('superadmin@e2e.test', 'superadmin', $team, 'Sue', 'Super');

        $this->finishedContest($team, $organizer, $participant);
        $this->publicContent($team, $organizer);

        // Page texts and images, as a team sets them in Nova
        (new DemoTeamSeeder)->pageContent($team);
    }

    /** Last year's contest: ranked works, a diploma, works shown on the results page. */
    protected function finishedContest(Team $team, User $organizer, User $participant): void
    {
        $finished = $this->contest($team, $organizer, 'E2E last year', [
            'start_date' => today()->subYear(), 'end_date' => today()->subYear()->addDays(30),
            'jury_date' => today()->subYear()->addDays(35), 'ceremony_date' => today()->subYear()->addDays(45),
        ]);

        $images = $this->images();
        $works = [];

        foreach (['Danube delta' => 1, 'Old bridge' => 2, 'Fishermen' => 3] as $name => $rank) {
            $work = new Work;
            $work->forceFill([
                'name' => $name,
                'description' => "{$name}, painted for last year's contest.",
                'file_path' => $images[$rank - 1] ?? null,
                'video_url' => isset($images[$rank - 1]) ? null : 'https://www.youtube.com/watch?v=e2e'.$rank,
                'contest_id' => $finished->id,
                'user_id' => $participant->id,
                'rank' => $rank,
                'total_score' => 30 - $rank * 3,
                'view_on_front' => $rank <= 2,
            ])->save();

            WorkDetails::create([
                'work_id' => $work->id, 'full_name' => 'Ana Maria Pop', 'city' => 'Galati', 'school' => 'School 1',
                'mentor' => 'Ion Ionescu', 'type' => 'photo', 'age_group' => '12-18', 'year' => '7',
            ]);

            $works[$rank] = $work;

            // Scored and finalized by the judge, so results can be recalculated
            $score = Score::create([
                'work_id' => $work->id,
                'user_id' => User::where('email', 'judge@e2e.test')->value('id'),
                'creativity_score' => 10 - $rank,
                'link_score' => 9 - $rank,
                'aesthetic_score' => 8 - $rank,
            ]);
            $score->forceFill(['is_finalized' => true])->saveQuietly();
        }

        Diploma::create([
            'user_id' => $participant->id, 'contest_id' => $finished->id,
            'work_id' => $works[1]->id, 'description' => $finished->description,
        ]);
    }

    protected function publicContent(Team $team, User $organizer): void
    {
        $images = $this->images();

        $blog = new Blog(['title' => 'Winners announced', 'content' => '<p>The winners of last year\'s Danube Art Master are online.</p>', 'image' => $images[0] ?? 'blog/none.jpg', 'user_id' => $organizer->id]);
        $blog->team_id = $team->id;
        $blog->save();

        Gallery::create(['title' => 'Gallery winner', 'image' => $images[1] ?? 'gallery/none.jpg', 'contestant' => 'Ion Pop', 'year' => today()->subYear()->year, 'team_id' => $team->id]);

        $sponsor = new Sponsor(['name' => 'Danube Fund', 'image' => $images[2] ?? 'sponsors/none.png', 'url' => 'https://example.org', 'type' => 'sponsor']);
        $sponsor->team_id = $team->id;
        $sponsor->saveQuietly();

        $testimonial = new Testimonials(['name' => 'Maria', 'location' => 'Galati', 'rating' => 5, 'text' => 'A wonderful contest for our pupils.']);
        $testimonial->team_id = $team->id;
        $testimonial->save();
    }

    /**
     * Images already on the public disk (not writable by the E2E server), so the
     * pages have something to show; works fall back to videos where there are none.
     *
     * @return array<int, string>
     */
    protected function images(): array
    {
        return collect(Storage::disk('public')->files())
            ->filter(fn ($file) => preg_match('/\.(jpe?g|png|webp)$/i', $file))
            ->sort()
            ->take(3)
            ->values()
            ->all();
    }

    protected function user(string $email, string $role, Team $team, string $first, string $last): User
    {
        $user = User::create([
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'password' => Hash::make(self::PASSWORD),
            'role' => $role,
            'email_verified_at' => now(),
        ]);
        $user->forceFill(['current_team_id' => $team->id])->save();
        $team->users()->attach($user);

        return $user;
    }

    protected function contest(Team $team, User $creator, string $name, array $dates): Contest
    {
        $contest = new Contest;
        $contest->forceFill($dates + [
            'name' => $name,
            'type' => json_encode(['photo', 'video']),
            'phase' => 'local',
            'rules' => 'E2E rules',
            'description' => 'For taking part',
            'user_id' => $creator->id,
            'team_id' => $team->id,
        ])->save();

        return $contest;
    }
}
