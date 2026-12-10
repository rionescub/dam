<?php

namespace Tests\Feature\Filament;

use App\Filament\Widgets\DashboardStats;
use App\Filament\Widgets\NeedsAttention;
use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithFilament;
use Tests\TestCase;

/** The admin's home page: welcome, the country's numbers and its to-do list. */
class DashboardTest extends TestCase
{
    use InteractsWithFilament, RefreshDatabase;

    public function test_home_shows_the_countrys_numbers_and_what_needs_doing(): void
    {
        $this->travelTo(Carbon::parse('2026-09-10 12:00'));
        $ro = Team::factory()->create(['link' => 'ro', 'name' => 'Romania']);
        $hu = Team::factory()->create(['link' => 'hu', 'name' => 'Hungary']);
        $admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $ro->id, 'first_name' => 'Ana']);
        $this->actingAs($admin);
        $dates = ['start_date' => '2026-09-01', 'end_date' => '2026-10-14', 'jury_date' => '2026-10-20', 'ceremony_date' => '2026-11-07'];
        $open = Contest::factory()->create(['team_id' => $ro->id, 'name' => 'DAM Romania'] + $dates);
        Contest::factory()->create(['team_id' => $hu->id, 'name' => 'DAM Hungary'] + $dates);
        Work::factory()->count(2)->create(['contest_id' => $open->id]);

        $this->get('/manage/ro')->assertOk()->assertSee('Good afternoon, Ana')->assertSee('What needs doing');

        $this->actingInAdmin($admin, $ro);
        Livewire::test(DashboardStats::class)->assertSee('Open for submissions')->assertSee('New works');
        $items = Livewire::test(NeedsAttention::class)->instance()->items();

        $this->assertSame(['DAM Romania: no judges yet'], array_column($items, 'title'));
    }
}
