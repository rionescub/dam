<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Only contest:update-results runs on a schedule; the other contest commands
 * are run by hand.
 */
class ScheduleTest extends TestCase
{
    /** @return Collection<int, Event> */
    protected function scheduled(string $command)
    {
        return collect(app(Schedule::class)->events())
            ->filter(fn (Event $event) => str_contains((string) $event->command, $command));
    }

    public function test_results_are_checked_every_fifteen_minutes(): void
    {
        $events = $this->scheduled('contest:update-results');

        $this->assertCount(1, $events);
        $this->assertSame('*/15 * * * *', $events->first()->expression);
    }

    public function test_the_other_contest_commands_are_not_scheduled(): void
    {
        foreach (['contest:notify-end', 'contest:notify-new', 'contest:add-to-parent', 'app:send-to-international-contest'] as $command) {
            $this->assertCount(0, $this->scheduled($command), "{$command} should not be scheduled");
        }
    }
}
