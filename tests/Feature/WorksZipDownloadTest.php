<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Nova\Actions\DownloadWorksZip;
use App\Services\WorksZipExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Fields\ActionFields;
use Tests\TestCase;
use ZipArchive;

/**
 * Nova's "Download as ZIP" gives admins the selected works' files and a
 * works.csv, through a short-lived signed link.
 */
class WorksZipDownloadTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected User $admin;

    protected Contest $contest;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->team = Team::factory()->create(['link' => 'ro']);
        $this->admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->team->id]);
        $this->contest = Contest::factory()->create(['team_id' => $this->team->id]);
    }

    protected function tearDown(): void
    {
        File::delete(File::glob(WorksZipExporter::directory().'/works-*-u'.$this->admin->id.'-*.zip'));

        parent::tearDown();
    }

    protected function work(string $name, ?string $file = 'photo.jpg', array $attributes = [], ?Contest $contest = null): Work
    {
        $path = $file ? "works/{$this->contest->id}/".uniqid().'_'.$file : null;

        if ($file && $file !== 'missing.jpg') {
            Storage::disk('public')->put($path, UploadedFile::fake()->image($file)->getContent());
        }

        $work = Work::factory()->create(array_merge([
            'contest_id' => ($contest ?? $this->contest)->id,
            'name' => $name,
            'file_path' => $path,
            'video_url' => null,
        ], $attributes));

        WorkDetails::create([
            'work_id' => $work->id, 'full_name' => 'Ana Pop', 'city' => 'Galati',
            'type' => 'Pictură', 'age_group' => '10-14',
        ]);

        return $work;
    }

    /** Run the action as the admin; return the signed URL it sends the browser to. */
    protected function zipUrlFor(array $works): string
    {
        $this->actingAs($this->admin);

        $response = (new DownloadWorksZip)->handle(new ActionFields(collect(), collect()), collect($works));

        $this->assertArrayHasKey('download', $response, json_encode($response));

        return $response['download'];
    }

    /** Download the ZIP and return [entry names, works.csv rows]. */
    protected function download(string $url): array
    {
        $response = $this->actingAs($this->admin)->get($url)->assertOk();

        $copy = tempnam(sys_get_temp_dir(), 'zip');
        copy($response->baseResponse->getFile()->getPathname(), $copy);

        // Send it, as a real request does: that is when the ZIP is deleted
        ob_start();
        $response->baseResponse->sendContent();
        ob_end_clean();

        $zip = new ZipArchive;
        $zip->open($copy);
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = $zip->getNameIndex($i);
        }
        $csv = $zip->getFromName('works.csv');
        $zip->close();
        unlink($copy);

        // Fields can hold line breaks (the contact column): read it as CSV, not by line
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, substr($csv, 3)); // without the BOM
        rewind($stream);
        $header = fgetcsv($stream);
        $rows = [];
        while (($line = fgetcsv($stream)) !== false) {
            $rows[] = array_combine($header, $line);
        }
        fclose($stream);

        return [$entries, $rows];
    }

    public function test_the_zip_has_the_files_by_category_and_age_group_and_a_csv(): void
    {
        $sunset = $this->work('Apus la Dunăre');
        $river = $this->work('River');

        [$entries, $rows] = $this->download($this->zipUrlFor([$sunset, $river]));

        $this->assertEqualsCanonicalizing([
            "pictura/10-14/{$sunset->id}_apus-la-dunare.jpg",
            "pictura/10-14/{$river->id}_river.jpg",
            'works.csv',
        ], $entries);

        $this->assertCount(2, $rows);
        $this->assertSame('Apus la Dunăre', $rows[0]['title']);
        $this->assertSame("pictura/10-14/{$sunset->id}_apus-la-dunare.jpg", $rows[0]['zip_file']);
        $this->assertSame('10-14', $rows[0]['age_group']);
    }

    public function test_videos_and_missing_files_are_listed_but_not_zipped(): void
    {
        $video = $this->work('Film', null, ['video_url' => 'https://www.youtube.com/watch?v=abc']);
        $missing = $this->work('Lost', 'missing.jpg');

        [$entries, $rows] = $this->download($this->zipUrlFor([$video, $missing]));

        $this->assertSame(['works.csv'], $entries);
        $byId = collect($rows)->keyBy('id');
        $this->assertSame('video (link in file_path)', $byId[$video->id]['zip_file']);
        $this->assertSame('https://www.youtube.com/watch?v=abc', $byId[$video->id]['file_path']);
        $this->assertSame('file missing', $byId[$missing->id]['zip_file']);
    }

    public function test_works_of_another_team_are_left_out(): void
    {
        $own = $this->work('Own');
        $otherContest = Contest::factory()->create(['team_id' => Team::factory()->create(['link' => 'hu'])->id]);
        $foreign = $this->work('Foreign', contest: $otherContest);

        [, $rows] = $this->download($this->zipUrlFor([$own, $foreign]));

        $this->assertSame([(string) $own->id], array_column($rows, 'id'));
    }

    public function test_the_link_only_works_signed_unexpired_and_for_its_admin(): void
    {
        $url = $this->zipUrlFor([$this->work('River')]);
        $unsigned = strtok($url, '?').'?user='.$this->admin->id;

        $this->actingAs($this->admin)->get($unsigned)->assertForbidden();

        $other = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->team->id]);
        $this->actingAs($other)->get($url)->assertForbidden();

        $this->travel(WorksZipExporter::LINK_MINUTES + 1)->minutes();
        $this->actingAs($this->admin)->get($url)->assertForbidden();
    }

    public function test_the_zip_is_deleted_once_downloaded(): void
    {
        $url = $this->zipUrlFor([$this->work('River')]);

        $this->download($url);

        $this->actingAs($this->admin)->get($url)->assertNotFound();
    }
}
