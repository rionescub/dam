<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A diploma is written in its contest team's language (by team link), and
 * in English for teams without their own texts, instead of failing.
 */
class DiplomaLanguageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $views = sys_get_temp_dir().'/diploma-language-views-'.uniqid();
        File::ensureDirectoryExists($views);
        config(['view.compiled' => $views]);
    }

    protected function diplomaFor(Team $team): Diploma
    {
        User::factory()->create();
        $contest = Contest::factory()->create(['team_id' => $team->id, 'name' => 'Danube Art Master']);
        $work = Work::factory()->create(['contest_id' => $contest->id, 'rank' => 2]);
        WorkDetails::create([
            'work_id' => $work->id, 'full_name' => 'Ana Pop', 'city' => 'Galati',
            'school' => 'School 1', 'mentor' => 'Ion Ionescu', 'type' => 'photo', 'age_group' => '10-14',
        ]);

        return Diploma::create([
            'user_id' => $work->user_id,
            'contest_id' => $contest->id,
            'work_id' => $work->id,
            'description' => 'Diploma',
        ])->load('user', 'work', 'contest', 'work.details');
    }

    protected function render(Diploma $diploma): string
    {
        return view('pdf.diploma', compact('diploma'))->render();
    }

    /** @return array<string, array{string, string}> */
    public static function languages(): array
    {
        return [
            'Hungarian' => ['hu', 'Oklevél'],
            'Slovenian (sl)' => ['sl', 'Priznanje'],
            'German for Austria' => ['at', 'Teilnahme'],
            'German for Germany' => ['de', 'Teilnahme'],
            'English for the international team' => ['en', 'Certificate'],
            'English for Serbia (no texts yet)' => ['rs', 'Certificate'],
            'English for Moldova (no texts yet)' => ['md', 'Certificate'],
        ];
    }

    #[DataProvider('languages')]
    public function test_the_diploma_uses_its_teams_language(string $link, string $expected): void
    {
        $team = Team::factory()->create(['link' => $link]);
        $this->actingAs(User::factory()->create(['current_team_id' => $team->id]));

        $this->assertStringContainsString($expected, $this->render($this->diplomaFor($team)));
    }

    public function test_a_team_whose_id_used_to_crash_the_diploma_gets_one(): void
    {
        // Ids 5, 7 and 8 were mapped to languages without texts ("Undefined array key")
        $team = Team::factory()->create(['id' => 7, 'link' => 'rs']);
        $this->actingAs(User::factory()->create(['current_team_id' => $team->id]));

        $this->assertStringContainsString('Certificate', $this->render($this->diplomaFor($team)));
    }

    public function test_the_language_follows_the_contest_not_the_viewer(): void
    {
        $hungary = Team::factory()->create(['link' => 'hu']);
        $austria = Team::factory()->create(['link' => 'at']);
        $diploma = $this->diplomaFor($hungary);

        // e.g. a superadmin whose current team is Austria
        $this->actingAs(User::factory()->create(['role' => 'superadmin', 'current_team_id' => $austria->id]));

        $html = $this->render($diploma);

        $this->assertStringContainsString('Oklevél', $html);
        $this->assertStringNotContainsString('Teilnahme', $html);
    }
}
