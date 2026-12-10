<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Providers\NovaServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Nova\Nova;
use Tests\TestCase;

/**
 * The switch-over (PLAN-2027.md 2.7, config/admin.php): with
 * ADMIN_PANEL=filament the new admin answers at /admin, Nova is off, and
 * old Nova links open the matching new page.
 */
class SwitchOverTest extends TestCase
{
    use RefreshDatabase;

    protected Team $romania;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('admin.panel') !== 'filament') {
            $this->markTestSkipped('Checks the switched-over admin (ADMIN_PANEL=filament).');
        }

        $this->romania = Team::factory()->create(['link' => 'ro', 'name' => 'Romania']);
        $this->admin = User::factory()->create(['role' => 'admin', 'current_team_id' => $this->romania->id]);
    }

    public function test_the_new_admin_answers_at_admin(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('Organizer area');
        $this->get('/')->assertRedirect('/admin/login');
        $this->actingAs($this->admin)->get('/admin')->assertRedirect('/admin/ro');
        $this->actingAs($this->admin)->get('/admin/ro')->assertOk();
    }

    public function test_nova_is_off_for_everyone(): void
    {
        $super = User::factory()->create(['role' => 'superadmin', 'current_team_id' => $this->romania->id]);

        // Nova's own access check (checked directly: a /nova-api request
        // here crashes PHPUnit when RecalculateResultsTest ran first in the
        // same process; in a browser /nova and /nova-api answer 403)
        $this->actingAs($super);
        // Nova sets its access rule when it starts serving a request: set it
        // the same way here (starting Nova in a test crashes PHPUnit)
        (fn () => $this->authorization())->call(new NovaServiceProvider($this->app));
        $novaLetsIn = fn () => Nova::check(Request::create('/nova')->setUserResolver(fn () => $super));
        $this->assertFalse($novaLetsIn());

        // Nova lets everyone in on a "local" install: not after the switch-over
        $this->app['env'] = 'local';
        try {
            $this->assertFalse($novaLetsIn());
        } finally {
            $this->app['env'] = 'testing';
        }

        // The way back: ADMIN_PANEL=nova opens it again
        config(['admin.panel' => 'nova']);
        $this->assertTrue($novaLetsIn());
    }

    public function test_old_nova_links_open_the_matching_page(): void
    {
        $this->actingAs($this->admin);
        $contest = Contest::factory()->create(['team_id' => $this->romania->id]);
        $work = Work::factory()->create(['contest_id' => $contest->id]);
        $details = WorkDetails::create(['work_id' => $work->id, 'full_name' => 'A', 'city' => 'B', 'type' => 'img', 'age_group' => '6-11']);

        foreach ([
            '/admin/resources/contests' => '/admin/ro/contests',
            '/admin/resources/contests/new' => '/admin/ro/contests/create',
            "/admin/resources/contests/{$contest->id}" => "/admin/ro/contests/{$contest->id}",
            "/admin/resources/contests/{$contest->id}/edit" => "/admin/ro/contests/{$contest->id}/edit",
            "/admin/resources/works/{$work->id}" => "/admin/ro/works/{$work->id}",
            "/admin/resources/work-details/{$details->id}" => "/admin/ro/works/{$work->id}",
            '/admin/resources/users/5' => '/admin/ro/users',
            '/admin/resources/teams' => '/admin/ro/countries',
            '/admin/resources/works/lens/top-three' => '/admin/ro/works',
            '/admin/nova-settings/rules' => '/admin/ro/site-texts?section=rules',
            '/admin/nova-settings/nope' => '/admin/ro/site-texts?section=homepage',
            '/admin/dashboards/main' => '/admin/ro',
            '/admin/resources/nope' => '/admin/ro',
        ] as $old => $new) {
            $this->get($old)->assertRedirect(url($new));
        }
    }

    public function test_an_old_link_signs_in_first_then_opens(): void
    {
        $this->get('/admin/resources/contests')->assertRedirect(url('/admin/login'));
    }

    public function test_the_admins_own_links_still_work(): void
    {
        // Diploma PDFs and export downloads keep their /admin addresses
        $this->assertStringStartsWith(url('/admin/diplomas/'), route('diploma.download', 1));
        $this->assertStringStartsWith(url('/admin/works-zip/'), route('works-zip.download', ['file' => 'works-x.zip']));
    }
}
