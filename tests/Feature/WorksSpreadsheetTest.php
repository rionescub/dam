<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Nova\Actions\ExportWorksToExcel;
use App\Services\WorksSpreadsheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Nova\Fields\ActionFields;
use Rap2hpoutre\FastExcel\FastExcel;
use Tests\TestCase;

/**
 * "Export to Excel" on Works: one sheet with the work, the participant's
 * contact details, the result and every judge's scores, in results order.
 */
class WorksSpreadsheetTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Contest $contest;

    protected function setUp(): void
    {
        parent::setUp();

        $team = Team::factory()->create(['link' => 'ro']);
        $this->admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $team->id]);
        $this->actingAs($this->admin);

        $this->contest = Contest::factory()->create([
            'team_id' => $team->id,
            'name' => 'DAM',
            'start_date' => '2026-09-01',
        ]);
    }

    protected function work(string $title, string $type, int $rank, array $details = []): Work
    {
        $owner = User::factory()->create(['current_team_id' => $this->contest->team_id, 'email' => strtolower($title).'@example.com']);
        $work = Work::factory()->create([
            'contest_id' => $this->contest->id,
            'user_id' => $owner->id,
            'name' => $title,
            'file_path' => "works/{$title}.jpg",
            'rank' => $rank,
            'total_score' => 30 - $rank,
        ]);
        WorkDetails::create($details + [
            'work_id' => $work->id,
            'full_name' => "{$title} Author",
            'city' => 'Galati',
            'type' => $type,
            'age_group' => '6-11',
            'mentor' => 'Ion Mentor',
            'school' => 'School 1',
            'phone' => '0712345678',
        ]);

        return $work;
    }

    public function test_every_field_has_its_own_column(): void
    {
        $work = $this->work('River', 'img', 2);

        [$row] = app(WorksSpreadsheet::class)->rows(collect([$work]));

        $this->assertSame('River', $row['Title']);
        $this->assertSame('River Author', $row['Participant']);
        $this->assertSame('river@example.com', $row['Email']);
        $this->assertSame('0712345678', $row['Phone']);
        $this->assertSame('Ion Mentor', $row['Mentor']);
        $this->assertSame('School 1', $row['School']);
        $this->assertSame('Image', $row['Category']);
        $this->assertSame('6-11', $row['Age group']);
        $this->assertSame(2, $row['Rank']);
        $this->assertSame('DAM (2026)', $row['Contest']);
        $this->assertSame(asset('storage/works/River.jpg'), $row['Image / video']);
    }

    public function test_each_judge_has_their_own_score_columns(): void
    {
        $work = $this->work('River', 'img', 1);
        $other = $this->work('Lake', 'img', 2);
        $ana = User::factory()->create(['role' => 'judge', 'first_name' => 'Ana', 'last_name' => 'Pop']);
        $dan = User::factory()->create(['role' => 'judge', 'first_name' => 'Dan', 'last_name' => 'Ilie']);

        Score::factory()->create(['work_id' => $work->id, 'user_id' => $ana->id, 'creativity_score' => 9, 'link_score' => 8, 'aesthetic_score' => 7, 'is_finalized' => true]);
        Score::factory()->create(['work_id' => $work->id, 'user_id' => $dan->id, 'creativity_score' => 5, 'link_score' => 5, 'aesthetic_score' => 5, 'is_finalized' => false]);

        [$first, $second] = app(WorksSpreadsheet::class)->rows(collect([$other, $work]));

        $this->assertSame($work->id, $first['ID']);
        $this->assertEquals(9, $first['Ana Pop: creativity']);
        $this->assertEquals(24, $first['Ana Pop: total']);
        $this->assertEquals(15, $first['Dan Ilie: total']);
        $this->assertSame(2, $first['Scores given']);
        $this->assertSame('no', $first['All scores finalized']);

        // Same columns on every row, empty where a judge didn't score
        $this->assertSame(array_keys($first), array_keys($second));
        $this->assertSame('', $second['Ana Pop: total']);
    }

    public function test_rows_are_in_results_order(): void
    {
        $videoFirst = $this->work('Film', 'video', 1);
        $imageSecond = $this->work('Lake', 'img', 2);
        $imageFirst = $this->work('River', 'img', 1);
        $olderImageFirst = $this->work('Sea', 'img', 1, ['age_group' => '12-18']);

        $rows = app(WorksSpreadsheet::class)->rows(collect([$olderImageFirst, $videoFirst, $imageSecond, $imageFirst]));

        // Category, then the youngest age group first, then rank
        $this->assertSame([$imageFirst->id, $imageSecond->id, $olderImageFirst->id, $videoFirst->id], array_column($rows, 'ID'));
    }

    public function test_the_action_downloads_an_xlsx_file(): void
    {
        $work = $this->work('River', 'img', 1);

        $response = (new ExportWorksToExcel)->handle(new ActionFields(collect(), collect()), collect([$work]));
        $this->assertArrayHasKey('download', $response, json_encode($response));

        $download = $this->get($response['download'])->assertOk();
        $file = $download->baseResponse->getFile()->getPathname();
        $copy = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        copy($file, $copy);

        $rows = (new FastExcel)->import($copy);
        unlink($copy);

        $this->assertSame('River', $rows->first()['Title']);
        $this->assertSame('river@example.com', $rows->first()['Email']);
    }

    public function test_another_admin_cant_use_the_link(): void
    {
        $work = $this->work('River', 'img', 1);
        $response = (new ExportWorksToExcel)->handle(new ActionFields(collect(), collect()), collect([$work]));

        $this->actingAs(User::factory()->create(['role' => 'admin', 'current_team_id' => $this->contest->team_id]))
            ->get($response['download'])
            ->assertForbidden();
    }
}
