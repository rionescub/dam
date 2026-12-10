<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\SiteTexts;
use App\Models\Team;
use App\Models\User;
use App\Repositories\TeamSettingsRepository;
use App\Settings\SiteSections;
use App\Settings\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithFilament;
use Tests\TestCase;

/**
 * The site's page texts in the Filament admin: every page Nova had, saved
 * per country where Nova saved them, so the site and both admins agree.
 */
class SiteTextsTest extends TestCase
{
    use InteractsWithFilament, RefreshDatabase;

    protected Team $romania;

    protected Team $hungary;

    protected User $organizer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->romania = Team::factory()->create(['link' => 'ro', 'name' => 'Romania']);
        $this->hungary = Team::factory()->create(['link' => 'hu', 'name' => 'Hungary']);
        $this->organizer = User::factory()->create(['role' => 'organizer', 'current_team_id' => $this->romania->id]);
    }

    public function test_every_page_of_the_site_opens(): void
    {
        $this->actingAs($this->organizer);

        foreach (array_keys(SiteSettings::PAGES) as $section) {
            $this->get("/admin/ro/site-texts?section={$section}")->assertOk()->assertSee(SiteSettings::PAGES[$section]);
        }

        $this->get('/admin/ro/site-texts?section=nope')->assertNotFound();
    }

    public function test_the_list_has_every_setting_nova_had(): void
    {
        $count = collect(array_keys(SiteSettings::PAGES))->sum(fn ($p) => count(SiteSettings::fields($p)));

        // Nova's 244, plus the home page's contest banner (7) and the
        // artworks' status lines on My account (5) and the send-art steps (16)
        $this->assertSame(244 + 7 + 5 + 16, $count);
        $this->assertContains('home_title', array_column(SiteSettings::fields('homepage'), 'key'));
    }

    public function test_each_page_is_split_into_the_parts_of_the_site(): void
    {
        $this->assertSame([], SiteSections::problems());

        foreach (array_keys(SiteSettings::PAGES) as $page) {
            $sections = SiteSections::for($page);
            $placed = collect($sections)->flatMap(fn ($s) => array_column($s['fields'], 'key'));

            // Every text of the page shows once, and none waits under "Other texts"
            $this->assertEqualsCanonicalizing(array_column(SiteSettings::fields($page), 'key'), $placed->all(), $page);
            $this->assertNotContains('Other texts', array_column($sections, 'title'), $page);
        }

        // Labels drop what the part already says
        $hero = SiteSections::for('homepage')[0];
        $this->assertSame('Hero', $hero['tag']);
        $this->assertSame('Title', $hero['fields'][0]['label']);
    }

    public function test_a_page_shows_its_parts_with_their_tags_and_links_to_them(): void
    {
        $this->actingAs($this->organizer);

        $this->get('/admin/ro/site-texts?section=homepage')->assertOk()
            ->assertSeeInOrder(['Parts of this page', 'Hero', 'Top of the page', 'Contest stages', 'Video', 'Testimonials', 'Cookie notice'])
            ->assertSee('href="#part-1"', false)
            ->assertSee('id="part-1"', false)
            ->assertSee('7 texts');
    }

    public function test_texts_are_saved_for_the_country_only(): void
    {
        (new TeamSettingsRepository($this->hungary->id, 'homepage'))->setSetting('home_title', 'Szia');
        (new TeamSettingsRepository($this->romania->id, 'homepage'))->setSetting('home_title', 'Old');
        $this->actingInAdmin($this->organizer, $this->romania);

        Livewire::withQueryParams(['section' => 'homepage'])
            ->test(SiteTexts::class)
            ->assertSet('data.home_title', 'Old')
            ->set('data.home_title', 'Danube Art Master 2027')
            ->call('save')
            ->assertHasNoErrors()
            ->assertNotified();

        $this->assertSame('Danube Art Master 2027', (new TeamSettingsRepository($this->romania->id))->getSetting('home_title'));
        $this->assertSame('Szia', (new TeamSettingsRepository($this->hungary->id))->getSetting('home_title'));
        // The row keeps its page group (what Nova and the seeders use)
        $this->assertSame('homepage', \DB::table('nova_settings')->where('team_id', $this->romania->id)->where('key', 'home_title')->value('group'));
    }

    public function test_a_replaced_picture_is_stored_and_the_old_one_deleted(): void
    {
        Storage::disk('public')->put('old-hero.jpg', 'x');
        (new TeamSettingsRepository($this->romania->id, 'homepage'))->setSetting('hero_background_image', 'old-hero.jpg');
        $this->actingInAdmin($this->organizer, $this->romania);

        Livewire::withQueryParams(['section' => 'homepage'])
            ->test(SiteTexts::class)
            ->set('data.hero_background_image', [])
            ->set('data.hero_background_image', [UploadedFile::fake()->image('hero.jpg')])
            ->call('save')
            ->assertHasNoErrors();

        $path = (new TeamSettingsRepository($this->romania->id))->getSetting('hero_background_image');
        $this->assertNotSame('old-hero.jpg', $path);
        Storage::disk('public')->assertExists($path);
        Storage::disk('public')->assertMissing('old-hero.jpg');
    }

    public function test_a_replaced_picture_still_used_elsewhere_is_kept(): void
    {
        // The same file as another country's logo, another page's banner and a sponsor
        Storage::disk('public')->put('shared.jpg', 'x');
        (new TeamSettingsRepository($this->romania->id, 'translations'))->setSetting('website_logo', 'shared.jpg');
        (new TeamSettingsRepository($this->hungary->id, 'translations'))->setSetting('website_logo', 'shared.jpg');
        $this->actingInAdmin($this->organizer, $this->romania);

        Livewire::withQueryParams(['section' => 'translations'])
            ->test(SiteTexts::class)
            ->set('data.website_logo', [])
            ->set('data.website_logo', [UploadedFile::fake()->image('logo.png')])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNotSame('shared.jpg', (new TeamSettingsRepository($this->romania->id))->getSetting('website_logo'));
        Storage::disk('public')->assertExists('shared.jpg');

        // Once nothing uses it any more, the next replacement deletes it
        \DB::table('nova_settings')->where('team_id', $this->hungary->id)->where('key', 'website_logo')->update(['value' => 'other.png']);
        \DB::table('sponsors')->insert(['name' => 'Fund', 'image' => 'shared.jpg', 'type' => 'sponsor', 'team_id' => $this->hungary->id]);
        (new TeamSettingsRepository($this->romania->id, 'translations'))->setSetting('website_logo', 'shared.jpg');

        Livewire::withQueryParams(['section' => 'translations'])
            ->test(SiteTexts::class)
            ->set('data.website_logo', [])
            ->set('data.website_logo', [UploadedFile::fake()->image('logo.png')])
            ->call('save');
        Storage::disk('public')->assertExists('shared.jpg');

        \DB::table('sponsors')->delete();
        (new TeamSettingsRepository($this->romania->id, 'translations'))->setSetting('website_logo', 'shared.jpg');

        Livewire::withQueryParams(['section' => 'translations'])
            ->test(SiteTexts::class)
            ->set('data.website_logo', [])
            ->set('data.website_logo', [UploadedFile::fake()->image('logo.png')])
            ->call('save');
        Storage::disk('public')->assertMissing('shared.jpg');
    }
}
