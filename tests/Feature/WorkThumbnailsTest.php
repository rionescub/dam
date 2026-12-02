<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Services\Thumbnails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uploaded images get a small JPEG copy for lists; PDFs don't.
 */
class WorkThumbnailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Mail::fake();
        User::factory()->create();
    }

    public function test_an_uploaded_image_gets_a_small_thumbnail(): void
    {
        $team = Team::factory()->create(['link' => 'ro']);
        $participant = User::factory()->create(['role' => 'contestant', 'current_team_id' => $team->id]);
        $contest = Contest::factory()->create([
            'team_id' => $team->id,
            'start_date' => now()->subDay(),
            'end_date' => now()->addWeek(),
            'jury_date' => now()->addWeeks(2),
            'ceremony_date' => now()->addWeeks(3),
        ]);

        $this->actingAs($participant)->postJson('/api/works', [
            'title' => 'River',
            'description' => 'Painted at the Danube.',
            'contest_id' => $contest->id,
            'file' => UploadedFile::fake()->image('river.png', 2400, 1200),
            'age_group' => '6-11',
            'full_name' => 'Ana Pop',
            'type' => 'img',
            'city' => 'Galati',
            'year' => '2026',
        ])->assertCreated();

        $work = Work::withoutGlobalScopes()->first();

        $this->assertSame(Thumbnails::pathFor($work->file_path), $work->thumbnail_path);
        Storage::disk('public')->assertExists($work->thumbnail_path);
        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($work->thumbnail_path));
        $this->assertSame([Thumbnails::MAX_SIZE, Thumbnails::MAX_SIZE / 2], [$width, $height]);
    }

    public function test_a_pdf_has_no_thumbnail(): void
    {
        Storage::disk('public')->put('works/1/poster.pdf', '%PDF-1.4');
        $work = Work::factory()->create(['file_path' => 'works/1/poster.pdf']);

        $this->assertNull($work->thumbnail_path);
    }

    public function test_the_command_makes_missing_thumbnails(): void
    {
        Storage::disk('public')->put('works/1/old.jpg', UploadedFile::fake()->image('old.jpg', 900, 900)->getContent());
        $work = Work::factory()->create(['file_path' => 'works/1/old.jpg']);
        Work::withoutGlobalScopes()->whereKey($work->id)->update(['thumbnail_path' => null]);

        $this->artisan('works:thumbnails')->assertSuccessful();

        $this->assertSame('works/1/thumbs/old.jpg', $work->fresh()->thumbnail_path);
        Storage::disk('public')->assertExists('works/1/thumbs/old.jpg');
    }
}
