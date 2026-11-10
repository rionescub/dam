<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FiltersContestsByOptions;
use App\Mail\NewContestAdded;
use App\Models\Contest;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class NotifyNewContest extends Command
{
    use FiltersContestsByOptions;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'contest:notify-new
                            {--team= : Only contests of this team (its link, e.g. ro)}
                            {--contest= : Only this contest ID, whenever it was added}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send notification emails to users when a new contest is added';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        // Get contests that have been added today
        $query = $this->contestsFromOptions(fn ($query) => $query->whereDate('created_at', Carbon::today()));

        if ($query === null) {
            return self::FAILURE;
        }

        $contests = $query->get();

        foreach ($contests as $contest) {
            // Get all users in the team of the contest
            $team = $contest->team; // Assuming Contest belongs to a Team
            $users = $team->users; // Assuming Team has a users relationship

            foreach ($users as $user) {
                // Send email to the user
                Mail::to($user->email)->send(new NewContestAdded($contest));
                $this->info("Email sent to {$user->email} for new Contest ID {$contest->id}");
            }
        }

        $this->info('All users have been notified for new contests.');

        return 0;
    }
}
