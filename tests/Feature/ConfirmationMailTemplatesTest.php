<?php

namespace Tests\Feature;

use App\Mail\UserConfirmationMail;
use App\Mail\WorkConfirmationMail;
use App\Models\Team;
use App\Models\User;
use App\Repositories\TeamSettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Account and artwork confirmation emails use the team's own template, the
 * default for teams without one, and a custom Nova email when set.
 */
class ConfirmationMailTemplatesTest extends TestCase
{
    use RefreshDatabase;

    protected function userOf(string $link): User
    {
        $team = Team::factory()->create(['link' => $link]);

        return User::factory()->create(['first_name' => 'Ana', 'current_team_id' => $team->id]);
    }

    protected function userMail(User $user): UserConfirmationMail
    {
        return (new UserConfirmationMail($user, 'https://example.test/verify?token=abc'))->build();
    }

    protected function workMail(User $user): WorkConfirmationMail
    {
        return (new WorkConfirmationMail($user))->build();
    }

    /** @return array<string, array{string, string, string}> */
    public static function teams(): array
    {
        return [
            'Germany' => ['de', 'emails.user_confirmation_de', 'emails.work_confirmation_de'],
            'Moldova' => ['md', 'emails.user_confirmation_md', 'emails.work_confirmation_md'],
            'Austria' => ['au', 'emails.user_confirmation_au', 'emails.work_confirmation_au'],
            'Romania' => ['ro', 'emails.user_confirmation_ro', 'emails.work_confirmation_ro'],
            'no template of its own' => ['xx', 'emails.user_confirmation', 'emails.work_confirmation_en'],
        ];
    }

    #[DataProvider('teams')]
    public function test_each_team_gets_its_template(string $link, string $userView, string $workView): void
    {
        $user = $this->userOf($link);

        $this->assertSame($userView, $this->userMail($user)->view);
        $this->assertSame($workView, $this->workMail($user)->view);
    }

    public function test_every_mapped_template_exists_and_renders(): void
    {
        foreach (['ro', 'hu', 'sl', 'au', 'de', 'md', 'ua', 'cz', 'rs', 'sk', 'bs', 'bih', 'en'] as $link) {
            $user = $this->userOf($link);

            foreach ([$this->userMail($user), $this->workMail($user)] as $mail) {
                $this->assertTrue(view()->exists($mail->view), "{$link}: {$mail->view} does not exist");
                $this->assertStringContainsString('Ana', $mail->render(), "{$link}: {$mail->view}");
            }
        }
    }

    public function test_the_new_templates_carry_the_verification_link(): void
    {
        foreach (['de', 'md'] as $link) {
            $this->assertStringContainsString(
                'https://example.test/verify?token=abc',
                $this->userMail($this->userOf($link))->render(),
                $link
            );
        }
    }

    public function test_a_custom_nova_email_still_wins(): void
    {
        $user = $this->userOf('de');
        (new TeamSettingsRepository($user->current_team_id, 'emails'))
            ->setSetting('email_user_confirmation', '<p>Hallo {first_name}, bitte bestätigen: {verification_url}</p>');

        $html = $this->userMail($user)->render();

        $this->assertStringContainsString('Hallo Ana, bitte bestätigen: https://example.test/verify?token=abc', $html);
    }
}
