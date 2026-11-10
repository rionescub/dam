<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FiltersContestsByOptions;
use Illuminate\Console\Command;
use App\Models\Contest;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use App\Mail\ContestEnded;
use Carbon\Carbon;

class NotifyContestEnd extends Command
{
    use FiltersContestsByOptions;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'contest:notify-end
                            {--team= : Only contests of this team (its link, e.g. ro)}
                            {--contest= : Only this contest ID, whatever its end date}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send notification emails to users when a contest ends';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        // Get contests that have just ended today
        $query = $this->contestsFromOptions(fn ($query) => $query->whereDate('end_date', Carbon::today()));

        if ($query === null) {
            return self::FAILURE;
        }

        $contests = $query->get();

        foreach ($contests as $contest) {
            // Get all users in the contest
            $users = $contest->users; // Assuming you have a relationship defined on the Contest model

            foreach ($users as $user) {
                // Send email to the user
                Mail::to($user->email)->send(new ContestEnded($contest));
                $this->info("Email sent to {$user->email} for Contest ID {$contest->id}");
            }
        }

        $this->info('All users have been notified for ended contests.');

        return 0;
    }
}
