<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Gallery;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The results page combines /gallery (curated Gallery rows) and /works-front
 * (works flagged "view on front", with their contest's year), so no work may
 * come from both.
 */
class GalleryApiTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create();
        $this->team = Team::factory()->create(['link' => 'ro']);
    }

    protected function frontWork(string $contestStart, array $attributes = []): Work
    {
        $contest = Contest::factory()->create(['team_id' => $this->team->id, 'start_date' => $contestStart]);
        $work = Work::factory()->create(array_merge(['contest_id' => $contest->id, 'view_on_front' => 1], $attributes));
        WorkDetails::create(['work_id' => $work->id, 'full_name' => 'Ana Pop', 'city' => 'B', 'type' => 'video', 'age_group' => '6-10', 'year' => '5th grade']);

        return $work;
    }

    public function test_the_gallery_has_only_curated_rows(): void
    {
        Gallery::create(['title' => 'Winner 2024', 'image' => 'gallery/a.jpg', 'contestant' => 'Ion', 'year' => 2024, 'team_id' => $this->team->id]);
        $this->frontWork('2025-09-01');

        $this->getJson('/api/gallery?link=ro')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.year', 2024)
            ->assertJsonCount(1, 'data.0.galleries')
            ->assertJsonPath('data.0.galleries.0.title', 'Winner 2024');
    }

    public function test_front_works_carry_their_contests_year_and_video(): void
    {
        $video = $this->frontWork('2025-09-01', ['video_url' => 'https://www.youtube.com/watch?v=abc']);
        $this->frontWork('2026-09-01');
        $hidden = $this->frontWork('2026-09-01', ['view_on_front' => 0]);

        $response = $this->getJson('/api/works-front?link=ro')->assertOk()->assertJsonCount(2);

        $works = collect($response->json())->keyBy('id');
        $this->assertSame(2025, $works[$video->id]['year'], 'the contest year, not the 2024 the page used to show');
        $this->assertSame('https://www.youtube.com/watch?v=abc', $works[$video->id]['video_url']);
        $this->assertArrayNotHasKey($hidden->id, $works->all());
    }

    public function test_an_unknown_team_is_not_found(): void
    {
        $this->getJson('/api/gallery?link=xx')->assertNotFound();
    }
}
