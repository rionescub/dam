<?php

namespace Database\Seeders;

use App\Models\Blog;
use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Gallery;
use App\Models\Score;
use App\Models\Sponsor;
use App\Models\Team;
use App\Models\Testimonials;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkDetails;
use App\Repositories\TeamSettingsRepository;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Demo data for every team, for staging and the E2E tests only (never production):
 *
 *   php artisan db:seed --class=DemoTeamSeeder
 *
 * Per team: an organizer, admin, judge and participant ({role}{@link}.demo.test,
 * password "demo-password"), last year's ranked contest, a contest being judged,
 * one open for submissions, works, a blog post, a gallery entry, a sponsor, a
 * testimonial, and English placeholder text for every page setting still empty.
 * Safe to run again: it only adds what is missing and never overwrites a setting.
 */
class DemoTeamSeeder extends Seeder
{
    public const PASSWORD = 'demo-password';

    /** Groups whose settings are not page text: custom emails override the built-in templates. */
    protected const SKIPPED_GROUPS = ['emails'];

    public function run(): void
    {
        foreach (Team::where('link', '!=', 'en')->get() as $team) {
            $this->seedTeam($team);
        }
    }

    public function seedTeam(Team $team): void
    {
        $users = [];
        foreach (['organizer', 'admin', 'judge', 'contestant'] as $role) {
            $users[$role] = $this->user($team, $role);
        }

        $this->contests($team, $users);
        $this->publicContent($team, $users['organizer']);
        $this->pageContent($team);
    }

    /** Fill every empty page setting of the team with placeholder text or an image. */
    public function pageContent(Team $team): void
    {
        $images = $this->images();
        $texts = $this->texts($team);

        foreach (glob(app_path('Nova/Settings/*.php')) as $file) {
            $group = strtolower(basename($file, '.php'));

            if (in_array($group, self::SKIPPED_GROUPS, true)) {
                continue;
            }

            $settings = new TeamSettingsRepository($team->id, $group);

            foreach (require $file as $index => $field) {
                $key = $field->attribute;

                if ($settings->getSetting($key) !== null) {
                    continue;
                }

                $value = $this->valueFor($field, $key, $texts, $images, $index);

                if ($value !== null) {
                    $settings->setSetting($key, $value);
                }
            }
        }
    }

    protected function valueFor($field, string $key, array $texts, array $images, int $index): ?string
    {
        $type = class_basename($field);

        return match (true) {
            array_key_exists($key, $texts) => $texts[$key],
            $type === 'Image' => $images === [] ? null : $images[$index % count($images)],
            $type === 'File' => null, // no PDFs to point at
            $type === 'Date' => now()->addDays(20 + $index)->toDateString(),
            $type === 'Number' => (string) (100 + $index * 10),
            $type === 'URL' => 'https://danubeartmaster.eu',
            $type === 'Trix' => '<p>'.e($this->fromLabel($field->name)).'.</p>',
            $type === 'Textarea' => $this->fromLabel($field->name).' for the Danube Art Master contest.',
            default => $this->fromLabel($field->name),
        };
    }

    /**
     * Readable text from a setting's label: "About Us Page Name" -> "About Us",
     * "Login Submit Button" -> "Submit".
     */
    protected function fromLabel(string $label): string
    {
        $text = preg_replace('/\b(Page Name|Translation|Field|Placeholder)\b/', '', $label);
        $text = preg_replace('/^(Login|Register|Reset Password|Contact Form|Artwork|Rate|Profile|Diploma|Verify Email)\s+/', '', trim($text));
        $text = preg_replace('/\s+(Button|Text|Title)$/', '', trim($text)) ?: $label;

        return Str::of($text)->squish()->ucfirst()->toString();
    }

    /** Hand-written text for the main page settings. */
    protected function texts(Team $team): array
    {
        $year = now()->year;
        $country = $team->name;

        return [
            'home_title' => "Danube Art Master {$year}",
            'home_subtitle1' => 'Draw, photograph or film the Danube',
            'home_subtitle2' => "The contest for pupils in {$country}",
            'home_description' => 'Danube Art Master invites children and teenagers to show what the river means to them. Send a drawing, a photo or a short video before the deadline.',
            'home_learn_more' => 'Learn more',
            'contest_status_open' => 'Submissions are open until {date}.',
            'contest_status_closed' => 'Submissions are closed. Judging starts on {date}.',
            'contest_status_judging' => 'Judging is in progress. Results on {date}.',
            'contest_status_upcoming' => 'The next contest opens on {date}.',
            'contest_status_results' => 'The results are out!',
            'contest_status_send_button' => 'Send your artwork',
            'contest_status_results_button' => 'See the results',
            'work_status_received' => 'Received. Submissions close on {date}.',
            'work_status_judging' => 'The jury is scoring it. Results on {date}.',
            'work_status_finished' => 'Judged. The results are out.',
            'work_status_diploma' => 'Your diploma is ready.',
            'work_status_closed' => 'Contest over.',
            'steps' => 'Steps',
            'form_next' => 'Next',
            'form_back' => 'Back',
            'draft_restored' => 'We kept what you filled in last time.',
            'start_over' => 'Start over',
            'rules_summary_title' => 'Before you send',
            'rules_summary_original' => 'The work is your own and made for this contest.',
            'rules_summary_files' => 'Drawings and photos: JPG, PNG, WEBP or PDF, up to 16 MB.',
            'rules_summary_video' => 'Videos: a public link (YouTube, Vimeo, Dropbox, or Google Drive shared with anyone), at most 60 seconds.',
            'read_full_rules' => 'Read the full rules',
            'artwork_submitted_next' => 'We sent you an email to confirm it. You can follow it on your profile.',
            'see_my_artworks' => 'See my artworks',
            'send_another' => 'Send another artwork',
            'video_checking' => 'Checking the link…',
            'video_ok' => 'Video found: it plays for everyone.',
            'video_unverified' => 'We could not check this link now; it will be checked again when you send.',
            'contest_title' => 'How the contest works',
            'contest_description' => 'Three steps from your first idea to the awards ceremony.',
            'contest_stage_1_title' => 'Submit your work',
            'contest_stage_1_desc' => 'Create an account and upload your artwork, photo or video.',
            'contest_stage_2_title' => 'Jury',
            'contest_stage_2_desc' => 'National judges score every work for creativity, theme and aesthetics.',
            'contest_stage_3_title' => 'Awards',
            'contest_stage_3_desc' => 'The best works win prizes and go on to the international contest.',
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'video_title' => 'Danube Art Master in one minute',
            'video_who' => 'Who we are',
            'video_description' => 'A contest organised every year by the Global Water Partnership and its national partners along the Danube.',
            'video_logged_description' => 'Ready? Send your work before the deadline.',
            'video_button_text' => 'Send your art',
            'testimonial_title' => 'What teachers say',
            'testimonial_description' => 'Schools from all over the country have taken part.',
            'cookies_text' => 'This site uses cookies to keep you logged in.',
            // Texts with placeholders or whole sentences (the labels would not read well)
            'rate_progress' => '{scored} / {total} scored · {finalized} finalized',
            'rate_finalize_confirm' => 'Finalize? The scores for this artwork can no longer be changed.',
            'rate_finalize_yes' => 'Yes, finalize',
            'file_too_large' => 'This file is larger than {max} MB. Please choose a smaller one.',
            'artwork_file_help' => 'JPG, PNG, WEBP or PDF, up to 16 MB.',
            'recaptcha_not_ready' => 'The security check has not loaded yet. Wait a few seconds and try again.',
            'results_empty' => 'No results have been published yet.',
            'profile_no_works' => 'You have not sent any artwork yet.',
            'not_found_title' => 'Page Not Found?',
            'not_found_text' => "Looks like the page you were looking for wasn't found.",
            'rate_click_image' => 'CLICK ON AN IMAGE TO OPEN AND ENLARGE IT',
            // The categories, shown under each artwork and in the jury's groups
            'artwork_type' => 'Category',
            'artwork_image_type' => 'Drawing or photo',
            'artwork_artwork_type' => 'Artwork',
            'artwork_video_type' => 'Video',
            'artowrk_en_title' => 'Title in English',
            'artwork_type_select' => 'Choose a category',
            'form_title' => 'Send your artwork',
            'artwork_6_11' => '6 to 11 years',
            'artwork_12_18' => '12 to 18 years',
            'rate_video_fallback' => 'Click here if you cannot see the video',
            'rate_not_scored' => 'Not scored yet',
            'cookie_policy_link' => 'privacy',
            'about_title' => 'About Danube Art Master',
            'about_description' => 'Danube Art Master is an art contest about the Danube river for pupils aged 6 to 18.',
            'about_metric_number' => '1200',
            'about_metric_number_text' => 'pupils took part last year',
            'about_metric_title' => 'A contest along the whole river',
            'about_metric_description' => 'From the Black Forest to the Black Sea, schools in every Danube country send their works.',
            'about_metric_button_text' => 'Read the rules',
            'about_open_title' => 'Submissions open',
            'about_open_text' => 'Upload your work from this day.',
            'about_close_title' => 'Submissions close',
            'about_close_text' => 'Last day to send a work.',
            'about_jury_title' => 'Jury',
            'about_jury_text' => 'The national jury scores the works.',
            'about_ceremony_title' => 'Ceremony',
            'about_ceremony_text' => 'The winners are announced.',
            'contact_title' => 'Contact us',
            'email_1' => "office@{$team->link}.demo.test",
            'email_2' => "contest@{$team->link}.demo.test",
            'contact_form_title' => 'Send us a message',
            'contact_form_name_field' => 'Your name',
            'contact_form_email_field' => 'Your email',
            'contact_form_subject_field' => 'Subject',
            'contact_form_message_field' => 'Message',
            'contact_form_submit_button' => 'Send message',
            'contact_form_success_message' => 'Thank you, your message was sent.',
            'contact_form_error_message' => 'Your message could not be sent. Please try again.',
            'rules_title' => 'Rules',
            'rules_content_title' => "Contest rules {$year}",
            'rules_content' => '<p>Pupils aged 6 to 18 can take part with one work per category: drawing, photo or video.</p><p>Works are scored for creativity, link to the Danube theme and aesthetics.</p>',
            'rules_pdf_button_text' => 'Download the rules',
            'results_title' => 'Results',
            'results_content_title' => 'Winners and gallery',
            'results_content' => '<p>The best works of previous years.</p>',
            'sponsors_title' => 'Sponsors',
            'sponsors_content' => 'Danube Art Master is made possible by our sponsors and partners.',
            'sponsors_cta_title' => 'Become a sponsor',
            'sponsors_cta_text' => 'Support young artists along the Danube.',
            'sponsors_cta_button_text' => 'Contact us',
            'terms_title' => 'Terms and conditions',
            'terms_content_title' => 'Terms and conditions',
            'terms_content' => '<p>By taking part you agree that your work may be shown on this site and at the ceremony.</p>',
            'privacy_title' => 'Privacy policy',
            'privacy_content_title' => 'How we use your data',
            'privacy_content' => '<p>We only use your data to run the contest and contact you about it.</p>',
            // Interface texts (Translations page) whose labels don't read as text
            'rate_art' => 'Rate',
            'rate_title' => 'Rate the works',
            'rate_no_contest' => 'There is no contest to judge right now.',
            'no_contest' => 'Submissions are closed at the moment.',
            'login_form_title' => 'Log in',
            'login_submit_button' => 'Log in',
            'login_register_text' => 'No account yet?',
            'login_wrong_credentials_message' => 'Wrong email or password.',
            'login_verify_email_message' => 'Please confirm your email address first.',
            'login_remember_field' => 'Remember me',
            'register_form_title' => 'Create an account',
            'register_first_name_field' => 'First name',
            'register_submit_button' => 'Register',
            'register_login_text' => 'Already have an account?',
            'register_success_message' => 'Your account has been created.',
            'register_error_message' => 'Your account could not be created.',
            'register_account_created' => 'Your account has been created. We have sent you an email: open the link in it to activate your account, then log in.',
            'register_already_registered_message' => 'This email address is already registered.',
            'register_congratulations_message' => 'You have successfully registered!',
            'register_verification_email_sent' => 'The passwords do not match.',
            'register_terms_field' => 'I accept the terms and conditions',
            'register_further_communications' => 'Send me news about the contest',
            'forgot_password_form_title' => 'Forgot your password?',
            'forgot_password_email_field' => 'Email',
            'forgot_password_submit_button' => 'Send reset link',
            'reset_password_form_title' => 'Choose a new password',
            'reset_password_submit_button' => 'Save password',
            'reset_link_sent' => 'We have emailed you a link to reset your password.',
            'reset_link_failed' => 'The reset link could not be sent.',
            'password_reset_success' => 'Your password has been changed.',
            'password_reset_failed' => 'Your password could not be changed.',
            'contact_success_message' => 'Thank you, your message was sent.',
            'contact_error_message' => 'Your message could not be sent.',
            'artwork_submitted_successfully' => 'Your work has been submitted. Good luck!',
            'artwork_already_submitted' => 'You have already submitted a work in this category.',
            'something_went_wrong' => 'Something went wrong. Please try again.',
            'profile' => 'My profile',
            'profile_error' => 'Your profile could not be saved.',
            'profile_success' => 'Your profile has been saved.',
            'profile_diploma_text' => 'Your diplomas',
            'verify_email_form_title' => 'Email confirmation',
            'verify_email_success_message' => 'Your email address is confirmed.',
            'verify_email_error_message' => 'This confirmation link is not valid.',
            'verify_email_already_verified_message' => 'Your email address was already confirmed.',
            'verify_email_loading_message' => 'Confirming your email address',
            'form_text' => 'Fields marked * are required.',
            'submit' => 'Submit',
            'video_text' => 'Paste a YouTube, Vimeo, Dropbox or Google Drive link.',
            'usefull_links' => 'Useful links',
            'facebook_link' => 'https://www.facebook.com/',
            'instagram_link' => 'https://www.instagram.com/',
            'youtube_link' => 'https://www.youtube.com/',
        ];
    }

    protected function user(Team $team, string $role): User
    {
        $user = User::firstOrCreate(
            ['email' => "{$role}@{$team->link}.demo.test"],
            [
                'first_name' => Str::ucfirst($role === 'contestant' ? 'participant' : $role),
                'last_name' => $team->name,
                'password' => Hash::make(self::PASSWORD),
                'role' => $role,
                'email_verified_at' => now(),
            ]
        );
        $user->forceFill(['current_team_id' => $team->id])->save();
        $team->users()->syncWithoutDetaching([$user->id]);

        return $user;
    }

    protected function contests(Team $team, array $users): void
    {
        $images = $this->images();
        $base = "{$team->name} demo";

        // Last year's contest: ranked, scored works, a diploma, works on the results page
        $finished = $this->contest($team, $users['organizer'], "{$base} - last year", [
            'start_date' => today()->subYear(), 'end_date' => today()->subYear()->addDays(30),
            'jury_date' => today()->subYear()->addDays(35), 'ceremony_date' => today()->subYear()->addDays(45),
        ]);

        if ($finished->wasRecentlyCreated) {
            foreach (['River at dawn' => 1, 'Old bridge' => 2, 'Fishermen' => 3] as $name => $rank) {
                $work = $this->work($finished, $users['contestant'], $name, $images[$rank - 1] ?? null, [
                    'rank' => $rank, 'total_score' => 30 - $rank * 3, 'view_on_front' => $rank <= 2,
                ]);
                $this->score($work, $users['judge'], 10 - $rank, true);

                if ($rank === 1) {
                    Diploma::create(['user_id' => $users['contestant']->id, 'contest_id' => $finished->id, 'work_id' => $work->id, 'description' => $finished->description]);
                }
            }
        }

        // Being judged now
        $judging = $this->contest($team, $users['organizer'], "{$base} - judging", [
            'start_date' => today()->subDays(40), 'end_date' => today()->subDays(10),
            'jury_date' => today()->subDay(), 'ceremony_date' => today()->addDays(10),
        ]);

        if ($judging->wasRecentlyCreated) {
            $this->work($judging, $users['contestant'], 'Danube delta', $images[0] ?? null);
            $this->work($judging, $users['contestant'], 'Boats', $images[1] ?? null);
            $judging->users()->syncWithoutDetaching([$users['judge']->id]);
        }

        // Open for submissions
        $this->contest($team, $users['organizer'], "{$base} - submissions", [
            'start_date' => today()->subDay(), 'end_date' => today()->addDays(20),
            'jury_date' => today()->addDays(25), 'ceremony_date' => today()->addDays(35),
        ]);
    }

    protected function contest(Team $team, User $creator, string $name, array $dates): Contest
    {
        $contest = Contest::withoutGlobalScopes()->firstOrNew(['team_id' => $team->id, 'name' => $name]);

        if (! $contest->exists) {
            $contest->forceFill($dates + [
                'type' => json_encode(['photo', 'video']),
                'phase' => 'local',
                'rules' => 'Demo rules',
                'description' => 'For taking part in Danube Art Master',
                'user_id' => $creator->id,
            ])->save();
        }

        return $contest;
    }

    protected function work(Contest $contest, User $owner, string $name, ?string $image, array $attributes = []): Work
    {
        $work = new Work;
        $work->forceFill($attributes + [
            'name' => $name,
            'title_en' => $name,
            'description' => "{$name}, a work about the Danube.",
            'description_en' => "{$name}, a work about the Danube.",
            'file_path' => $image,
            'video_url' => $image ? null : 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'contest_id' => $contest->id,
            'user_id' => $owner->id,
        ])->save();

        WorkDetails::create([
            'work_id' => $work->id, 'full_name' => "{$owner->first_name} {$owner->last_name}", 'city' => 'Demo city',
            'school' => 'Demo school', 'mentor' => 'Demo teacher', 'type' => 'artwork', 'age_group' => '12-18', 'year' => '7',
        ]);

        return $work;
    }

    protected function score(Work $work, User $judge, int $points, bool $finalized): void
    {
        $score = Score::create([
            'work_id' => $work->id, 'user_id' => $judge->id,
            'creativity_score' => $points, 'link_score' => max(1, $points - 1), 'aesthetic_score' => max(1, $points - 2),
        ]);
        $score->forceFill(['is_finalized' => $finalized])->saveQuietly();
    }

    protected function publicContent(Team $team, User $organizer): void
    {
        $images = $this->images();

        if (! Blog::where('team_id', $team->id)->exists()) {
            $blog = new Blog(['title' => 'Winners announced', 'content' => "<p>The winners of last year's contest in {$team->name} are online.</p>", 'image' => $images[0] ?? 'blog/none.jpg', 'user_id' => $organizer->id]);
            $blog->team_id = $team->id;
            $blog->save();
        }

        if (! Gallery::where('team_id', $team->id)->exists()) {
            Gallery::create(['title' => 'Gallery winner', 'image' => $images[1] ?? 'gallery/none.jpg', 'contestant' => 'Demo participant', 'year' => today()->subYear()->year, 'team_id' => $team->id]);
        }

        if (! Sponsor::withoutGlobalScopes()->where('team_id', $team->id)->exists()) {
            $sponsor = new Sponsor(['name' => 'Danube Fund', 'image' => $images[2] ?? 'sponsors/none.png', 'url' => 'https://example.org', 'type' => 'sponsor']);
            $sponsor->team_id = $team->id;
            $sponsor->saveQuietly();
        }

        if (! Testimonials::withoutGlobalScopes()->where('team_id', $team->id)->exists()) {
            $testimonial = new Testimonials(['name' => 'Maria', 'location' => 'Demo city', 'rating' => 5, 'text' => 'A wonderful contest for our pupils.']);
            $testimonial->team_id = $team->id;
            $testimonial->save();
        }
    }

    /**
     * Images already on the public disk, so pages have something to show;
     * works fall back to videos where there are none.
     *
     * @return array<int, string>
     */
    protected function images(): array
    {
        return collect(Storage::disk('public')->files())
            ->filter(fn ($file) => preg_match('/\.(jpe?g|png|webp)$/i', $file))
            ->sort()
            ->take(3)
            ->values()
            ->all();
    }
}
