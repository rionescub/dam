<?php

namespace App\Settings;

use Filament\Support\Icons\Heroicon;

/**
 * How the admin's site-text pages are laid out: each page of the site split
 * into the parts a visitor sees, top to bottom. Only the layout lives here;
 * the texts themselves stay in app/Settings/Definitions (read by Nova too).
 *
 * A section: title, tag (the part of the site, shown as a badge), where (one
 * line saying where it shows), icon, keys, and optionally strip (words left
 * out of the labels because the section already says them) and labels
 * (clearer labels for some keys). A key in no section lands in "Other texts",
 * so a new text is never hidden.
 */
class SiteSections
{
    /** @return array<string, list<array<string, mixed>>> */
    protected static function map(): array
    {
        $pageTop = fn (array $keys, array $strip) => [
            'title' => 'Top of the page',
            'tag' => 'Page heading',
            'where' => 'The picture across the top and the page\'s name over it.',
            'icon' => Heroicon::OutlinedPhoto,
            'keys' => $keys,
            'strip' => $strip,
        ];

        $document = fn (string $page, string $name, array $strip) => [
            $pageTop(["{$page}_banner_image", "{$page}_title"], $strip),
            [
                'title' => 'The text',
                'tag' => 'Content',
                'where' => "The {$name} itself, under the heading.",
                'icon' => Heroicon::OutlinedDocumentText,
                'keys' => ["{$page}_content_title", "{$page}_content"],
                'strip' => $strip,
            ],
            [
                'title' => 'PDF to download',
                'tag' => 'Download',
                'where' => 'A button under the text that opens the PDF. Without a PDF, no button shows.',
                'icon' => Heroicon::OutlinedArrowDownTray,
                'keys' => ["{$page}_pdf_file", "{$page}_pdf_button_text"],
                'strip' => $strip,
            ],
        ];

        return [
            'homepage' => [
                [
                    'title' => 'Top of the page',
                    'tag' => 'Hero',
                    'where' => 'The first screen visitors see: the big title, the text under it and the background.',
                    'icon' => Heroicon::OutlinedSparkles,
                    'keys' => ['home_title', 'home_subtitle1', 'home_subtitle2', 'home_description', 'home_learn_more', 'hero_background_image', 'overlay_image'],
                    'strip' => ['Home Page '],
                ],
                [
                    'title' => 'Contest stages',
                    'tag' => 'Section 1',
                    'where' => 'Three cards with the dates of the contest\'s stages.',
                    'icon' => Heroicon::OutlinedCalendarDays,
                    'keys' => ['contest_title', 'contest_description', 'contest_stage_1_title', 'contest_stage_1_desc', 'contest_stage_2_title', 'contest_stage_2_desc', 'contest_stage_3_title', 'contest_stage_3_desc'],
                    'strip' => ['Contest Stages ', 'Contest '],
                ],
                [
                    'title' => 'Video',
                    'tag' => 'Section 2',
                    'where' => 'The video with a short text and a button next to it.',
                    'icon' => Heroicon::OutlinedPlayCircle,
                    'keys' => ['video_url', 'video_title', 'video_who', 'video_description', 'video_logged_description', 'video_button_text'],
                    'strip' => ['Video '],
                    'labels' => ['video_logged_description' => 'Description for signed-in visitors', 'video_who' => 'Who are we'],
                ],
                [
                    'title' => 'Testimonials',
                    'tag' => 'Section 3',
                    'where' => 'The heading over the testimonials. The testimonials themselves are under Testimonials in the menu.',
                    'icon' => Heroicon::OutlinedChatBubbleLeftRight,
                    'keys' => ['testimonial_title', 'testimonial_description'],
                    'strip' => ['Testimonial '],
                ],
                [
                    'title' => 'Cookie notice',
                    'tag' => 'Bottom bar',
                    'where' => 'The bar at the bottom of the screen on a first visit.',
                    'icon' => Heroicon::OutlinedShieldCheck,
                    'keys' => ['cookies_text', 'cookie_policy_link', 'cookies_close'],
                    'strip' => ['Cookies ', 'Cookie '],
                    'labels' => ['cookie_policy_link' => 'Link to the cookie policy'],
                ],
            ],

            'about' => [
                $pageTop(['about_banner_image', 'about_title'], ['About ']),
                [
                    'title' => 'About the contest',
                    'tag' => 'Section 1',
                    'where' => 'The text about the contest, with three pictures and a number.',
                    'icon' => Heroicon::OutlinedInformationCircle,
                    'keys' => ['about_description', 'about_metric_number', 'about_metric_number_text', 'about_metric_title', 'about_metric_description', 'about_metric_image_1', 'about_metric_image_2', 'about_metric_image_3', 'about_metric_button_text'],
                    'strip' => ['About Metric ', 'About '],
                ],
                [
                    'title' => 'Key dates',
                    'tag' => 'Section 2',
                    'where' => 'Four steps of the contest, each with a date, a title and a short text.',
                    'icon' => Heroicon::OutlinedCalendarDays,
                    'keys' => ['about_open_date', 'about_open_title', 'about_open_text', 'about_close_date', 'about_close_title', 'about_close_text', 'about_jury_date', 'about_jury_title', 'about_jury_text', 'about_ceremony_date', 'about_ceremony_title', 'about_ceremony_text'],
                    'strip' => ['Contest '],
                ],
            ],

            'rules' => $document('rules', 'rules', ['Rules ']),
            'privacy' => $document('privacy', 'privacy policy', ['Privacy Policy ', 'Privacy ']),
            'terms' => $document('terms', 'terms and conditions', ['Terms and Conditions ', 'Terms ']),

            'results' => [
                $pageTop(['results_banner_image', 'results_title'], ['Results ']),
                [
                    'title' => 'Text over the results',
                    'tag' => 'Content',
                    'where' => 'A text shown above the winners. The winners themselves come from the contests.',
                    'icon' => Heroicon::OutlinedTrophy,
                    'keys' => ['results_content_title', 'results_content'],
                    'strip' => ['Results '],
                ],
            ],

            'sponsors' => [
                $pageTop(['sponsors_banner_image', 'sponsors_title'], ['Sponsors ']),
                [
                    'title' => 'Text',
                    'tag' => 'Content',
                    'where' => 'Shown over the logos. The logos are under Sponsors in the menu.',
                    'icon' => Heroicon::OutlinedDocumentText,
                    'keys' => ['sponsors_content'],
                    'strip' => ['Sponsors '],
                ],
                [
                    'title' => 'Become a sponsor',
                    'tag' => 'Call to action',
                    'where' => 'The box at the end inviting companies to support the contest.',
                    'icon' => Heroicon::OutlinedMegaphone,
                    'keys' => ['sponsors_cta_title', 'sponsors_cta_text', 'sponsors_cta_button_text'],
                    'strip' => ['Sponsors CTA '],
                ],
            ],

            'contact' => [
                $pageTop(['contact_banner_image', 'contact_title'], ['Contact ']),
                [
                    'title' => 'Ways to reach you',
                    'tag' => 'Content',
                    'where' => 'The email addresses or phone numbers next to the form.',
                    'icon' => Heroicon::OutlinedAtSymbol,
                    'keys' => ['email_1', 'email_2'],
                ],
                [
                    'title' => 'Contact form',
                    'tag' => 'Form',
                    'where' => 'The form\'s title, field names, button and the messages after sending.',
                    'icon' => Heroicon::OutlinedEnvelope,
                    'keys' => ['contact_form_title', 'contact_form_name_field', 'contact_form_email_field', 'contact_form_subject_field', 'contact_form_message_field', 'contact_form_submit_button', 'contact_form_success_message', 'contact_form_error_message'],
                    'strip' => ['Contact Form '],
                ],
            ],

            'translations' => [
                [
                    'title' => 'Logo and page pictures',
                    'tag' => 'Every page',
                    'where' => 'The logo on the top bar, and the picture over the account pages.',
                    'icon' => Heroicon::OutlinedPhoto,
                    'keys' => ['website_logo', 'website_banner'],
                    'strip' => ['Website '],
                ],
                [
                    'title' => 'Menu and page names',
                    'tag' => 'Top bar',
                    'where' => 'The names in the menu and at the top of each page.',
                    'icon' => Heroicon::OutlinedBars3,
                    'keys' => ['about_us_page_name', 'blog_page_name', 'my_account_page_name', 'send_art', 'rate_art', 'results_page_name', 'rules_page_name', 'sponsors_page_name', 'register_page_name', 'login_page_name', 'forgot_password_page_name', 'terms_page_name', 'terms_and_conditions_page_name', 'privacy_page_name', 'contact_us_page_name', 'open_menu', 'close_menu'],
                    'labels' => ['terms_and_conditions_page_name' => 'Terms and Conditions Page Name (older text)', 'open_menu' => 'Open menu (for screen readers)', 'close_menu' => 'Close menu (for screen readers)'],
                ],
                [
                    'title' => 'Footer',
                    'tag' => 'Bottom of every page',
                    'where' => 'The column titles and the social media links at the bottom.',
                    'icon' => Heroicon::OutlinedQueueList,
                    'keys' => ['usefull_links', 'company_links', 'facebook_link', 'instagram_link', 'youtube_link'],
                    'labels' => ['usefull_links' => 'Useful links (column title)', 'company_links' => 'Company links (column title)'],
                ],
                [
                    'title' => 'Contest banner',
                    'tag' => 'Home page',
                    'where' => 'The box on the home page saying where the contest stands. {date} is replaced by the date.',
                    'icon' => Heroicon::OutlinedMegaphone,
                    'keys' => ['contest_status_open', 'contest_status_closed', 'contest_status_judging', 'contest_status_upcoming', 'contest_status_results', 'contest_status_send_button', 'contest_status_results_button'],
                    'strip' => ['Banner: '],
                ],
                [
                    'title' => 'Sponsors strip',
                    'tag' => 'Home page',
                    'where' => 'The headings over the logos of sponsors, partners and supporters.',
                    'icon' => Heroicon::OutlinedBuildingOffice2,
                    'keys' => ['sponsors_name', 'partners_name', 'supporters_name'],
                ],
                [
                    'title' => 'Sign in',
                    'tag' => 'Account',
                    'where' => 'The sign-in page.',
                    'icon' => Heroicon::OutlinedArrowRightOnRectangle,
                    'keys' => ['login_form_title', 'login_email_field', 'login_password_field', 'login_remember_field', 'login_submit_button', 'login_register_text', 'login_register_button', 'login_wrong_credentials_message', 'login_verify_email_message', 'show_password', 'hide_password'],
                    'strip' => ['Login '],
                ],
                [
                    'title' => 'Create an account',
                    'tag' => 'Account',
                    'where' => 'The page where parents and teachers register.',
                    'icon' => Heroicon::OutlinedUserPlus,
                    'keys' => ['register_form_title', 'register_first_name_field', 'register_last_name_field', 'register_email_field', 'register_password_field', 'register_password_confirmation_field', 'register_terms_field', 'register_further_communications', 'register_submit_button', 'register_login_text', 'register_login_button', 'register_success_message', 'register_congratulations_message', 'register_account_created', 'register_error_message', 'register_already_registered_message', 'register_verification_email_sent', 'recaptcha_not_ready'],
                    'strip' => ['Register '],
                    'labels' => ['register_verification_email_sent' => 'Verification email sent message', 'register_further_communications' => 'Agree to further communications'],
                ],
                [
                    'title' => 'Confirm the email address',
                    'tag' => 'Account',
                    'where' => 'The page opened from the link in the confirmation email.',
                    'icon' => Heroicon::OutlinedEnvelopeOpen,
                    'keys' => ['verify_email_form_title', 'verify_email_loading_message', 'verify_email_success_message', 'verify_email_already_verified_message', 'verify_email_error_message', 'verify_email_goto_login_button'],
                    'strip' => ['Verify Email '],
                ],
                [
                    'title' => 'Forgotten password',
                    'tag' => 'Account',
                    'where' => 'Asking for a new password, and choosing it from the emailed link.',
                    'icon' => Heroicon::OutlinedKey,
                    'keys' => ['forgot_password_form_title', 'forgot_password_email_field', 'forgot_password_submit_button', 'reset_link_sent', 'reset_link_failed', 'reset_password_form_title', 'new_password_field', 'confirm_password_field', 'reset_password_submit_button', 'password_reset_success', 'password_reset_failed'],
                    'strip' => ['Forgot Password ', 'Reset Password '],
                    'labels' => ['reset_link_failed' => 'Reset link not sent message'],
                ],
                [
                    'title' => 'Send art: the form',
                    'tag' => 'Send art',
                    'where' => 'The headings, fields and choices of the form for sending an artwork.',
                    'icon' => Heroicon::OutlinedPaintBrush,
                    'keys' => ['form_title', 'form_text', 'steps', 'form_next', 'form_back', 'artwork_information', 'artwork_title', 'artowrk_en_title', 'artwork_description', 'description_en', 'artwork_type', 'artwork_type_select', 'artwork_artwork_type', 'artwork_image_type', 'artwork_video_type', 'artwork_age_group', 'artwork_age_group_select', 'artwork_6_11', 'artwork_12_18', 'participant_information', 'participant_name', 'participant_country', 'participant_county', 'participant_city', 'school_information', 'school_name', 'school_address', 'school_year', 'school_mentor', 'school_phone', 'upload_artwork', 'artwork_photo', 'artwork_file_help', 'artwork_url', 'video_text', 'submit'],
                    'strip' => ['Send art: '],
                ],
                [
                    'title' => 'Send art: help and messages',
                    'tag' => 'Send art',
                    'where' => 'The rules in short, the saved draft, the video check and what shows after sending.',
                    'icon' => Heroicon::OutlinedChatBubbleBottomCenterText,
                    'keys' => ['rules_summary_title', 'rules_summary_original', 'rules_summary_files', 'rules_summary_video', 'read_full_rules', 'draft_restored', 'start_over', 'video_checking', 'video_ok', 'video_unverified', 'file_too_large', 'no_contest', 'artwork_submitted_successfully', 'artwork_submitted_next', 'artwork_already_submitted', 'see_my_artworks', 'send_another'],
                    'strip' => ['Send art: '],
                ],
                [
                    'title' => 'My account',
                    'tag' => 'Account',
                    'where' => 'The participant\'s pages: their artworks with where each stands, diplomas and settings.',
                    'icon' => Heroicon::OutlinedUserCircle,
                    'keys' => ['profile', 'profile_works', 'profile_no_works', 'work_status_received', 'work_status_judging', 'work_status_finished', 'work_status_diploma', 'work_status_closed', 'profile_diploma', 'profile_diploma_text', 'profile_settings', 'profile_details', 'profile_success', 'profile_error', 'profile_logout', 'logging_out'],
                    'strip' => ['Profile ', 'Artwork status: '],
                    'labels' => ['profile' => 'Page name'],
                ],
                [
                    'title' => 'Rating (judges)',
                    'tag' => 'Judges',
                    'where' => 'The page where judges score the artworks.',
                    'icon' => Heroicon::OutlinedStar,
                    'keys' => ['rate_title', 'rate_description', 'rate_no_contest', 'rate_progress', 'rate_artworks', 'rate_creativity_score', 'rate_theme_score', 'rate_aesthetic_score', 'rate_not_scored', 'rate_save_button', 'rate_finalize_button', 'rate_finalize_confirm', 'rate_finalize_yes', 'rate_click_image', 'rate_details', 'rate_video_fallback'],
                    'strip' => ['Rate '],
                ],
                [
                    'title' => 'Results and contact',
                    'tag' => 'Messages',
                    'where' => 'What the results page says without results, and the messages after the contact form.',
                    'icon' => Heroicon::OutlinedTrophy,
                    'keys' => ['results_empty', 'contact_success_message', 'contact_error_message'],
                ],
                [
                    'title' => 'Buttons and messages used everywhere',
                    'tag' => 'Every page',
                    'where' => 'Common buttons, waiting and error messages, the picture viewer and the page-not-found page.',
                    'icon' => Heroicon::OutlinedCursorArrowRays,
                    'keys' => ['loading', 'please_wait', 'sending', 'something_went_wrong', 'network_error', 'cancel', 'close', 'previous', 'next', 'enlarge_image', 'not_found_title', 'not_found_text', 'back_to_home'],
                ],
            ],

            'emails' => [
                [
                    'title' => 'Emails sent to participants',
                    'tag' => 'Email',
                    'where' => 'Sent by the site on its own, to the participant.',
                    'icon' => Heroicon::OutlinedEnvelope,
                    'keys' => ['email_user_confirmation', 'email_work_confirmation'],
                    'labels' => ['email_user_confirmation' => 'After registering (confirm the email address)', 'email_work_confirmation' => 'After sending an artwork'],
                ],
            ],
        ];
    }

    /**
     * The sections of one page, each with its fields (as SiteSettings::fields
     * gives them, label made clearer), in the site's order; texts in no
     * section come last under "Other texts".
     *
     * @return list<array{title: string, tag: string, where: string, icon: mixed, fields: list<array{key: string, label: string, type: string}>}>
     */
    public static function for(string $page): array
    {
        $fields = collect(SiteSettings::fields($page))->keyBy('key');
        $placed = [];
        $sections = [];

        foreach (static::map()[$page] ?? [] as $section) {
            $list = [];

            foreach ($section['keys'] as $key) {
                if (! $fields->has($key) || isset($placed[$key])) {
                    continue;
                }
                $placed[$key] = true;
                $field = $fields[$key];
                $field['label'] = $section['labels'][$key] ?? static::shorten($field['label'], $section['strip'] ?? []);
                $list[] = $field;
            }

            if ($list) {
                $sections[] = ['title' => $section['title'], 'tag' => $section['tag'], 'where' => $section['where'], 'icon' => $section['icon'], 'fields' => $list];
            }
        }

        $rest = $fields->reject(fn ($f, $key) => isset($placed[$key]))->values()->all();

        if ($rest) {
            $sections[] = ['title' => 'Other texts', 'tag' => 'More', 'where' => 'Texts not placed in a section above yet.', 'icon' => Heroicon::OutlinedEllipsisHorizontalCircle, 'fields' => $rest];
        }

        return $sections;
    }

    /** "Home Page Title" in the hero section reads "Title". */
    protected static function shorten(string $label, array $strip): string
    {
        $label = trim($label);

        foreach ($strip as $prefix) {
            if (stripos($label, $prefix) === 0 && strlen($label) > strlen($prefix)) {
                $label = substr($label, strlen($prefix));
                break;
            }
        }

        return ucfirst($label);
    }

    /** Keys placed twice, or placed but not a text of the page (for the tests). */
    public static function problems(): array
    {
        $problems = [];

        foreach (static::map() as $page => $sections) {
            $known = array_column(SiteSettings::fields($page), 'key');
            $seen = [];

            foreach ($sections as $section) {
                foreach ($section['keys'] as $key) {
                    if (! in_array($key, $known, true)) {
                        $problems[] = "{$page}: {$key} is not a text of the page";
                    }
                    if (isset($seen[$key])) {
                        $problems[] = "{$page}: {$key} is in two sections";
                    }
                    $seen[$key] = true;
                }
            }
        }

        return $problems;
    }
}
