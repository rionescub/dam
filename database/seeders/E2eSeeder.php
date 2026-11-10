<?php

namespace Database\Seeders;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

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
