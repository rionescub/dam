<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Nova\Actions\GenerateDiplomaPDF;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Fields\ActionFields;
use Tests\TestCase;

/**
 * Nova's "Generate Diploma PDF" downloads the diploma through the admin
 * route, which only serves diplomas of the admin's team.
 */
class GenerateDiplomaPdfTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Diploma $diploma;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $views = sys_get_temp_dir().'/diploma-action-views-'.uniqid();
        File::ensureDirectoryExists($views);
        config(['view.compiled' => $views, 'dompdf.options.font_cache' => sys_get_temp_dir().'/dompdf-fonts-'.uniqid()]);

        $team = Team::factory()->create(['link' => 'hu']);
        $this->admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $team->id]);
        $this->diploma = $this->diplomaIn($team);
    }

    protected function diplomaIn(Team $team): Diploma
    {
        $contest = Contest::factory()->create(['team_id' => $team->id]);
        $work = Work::factory()->create(['contest_id' => $contest->id]);
        WorkDetails::create(['work_id' => $work->id, 'full_name' => 'Ana Pop', 'city' => 'B', 'school' => 'S', 'mentor' => 'M', 'type' => 'photo', 'age_group' => '6-10']);

        return Diploma::create(['user_id' => $work->user_id, 'contest_id' => $contest->id, 'work_id' => $work->id, 'description' => 'D']);
    }

    public function test_it_downloads_the_diploma_as_pdf(): void
    {
        $this->actingAs($this->admin);

        $response = (new GenerateDiplomaPDF)->handle(new ActionFields(collect(), collect()), collect([$this->diploma]));

        $this->assertSame(route('diploma.download', $this->diploma), $response['download']);
        $this->assertSame("diploma_{$this->diploma->id}.pdf", $response['name']);

        $pdf = $this->get($response['download'])->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $pdf->assertHeader('content-type', 'application/pdf');
    }

    public function test_the_route_refuses_another_teams_diploma(): void
    {
        $other = $this->diplomaIn(Team::factory()->create(['link' => 'sl']));

        $this->actingAs($this->admin)->get(route('diploma.download', $other))->assertNotFound();
    }
}
