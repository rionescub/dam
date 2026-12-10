<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Contests\ContestResource;
use App\Filament\Resources\Works\WorkResource;
use App\Filament\Support\Tenant;
use App\Models\Contact;
use App\Models\Contest;
use App\Support\ContestOverview;
use Filament\Widgets\Widget;

/**
 * "What needs doing": the dashboard's to-do list, built from the running
 * contests, so an admin knows where to click without a manual.
 */
class NeedsAttention extends Widget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    // Shown with the page, not after it
    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.needs-attention';

    /** @return list<array{level: string, title: string, text: string, url: ?string, action: ?string}> */
    public function items(): array
    {
        $items = [];
        $active = Tenant::contests()
            ->where('start_date', '<=', now()->addDays(14))
            ->where('ceremony_date', '>=', now()->subDay())
            ->orderBy('start_date')
            ->get();

        foreach ($active as $contest) {
            $o = new ContestOverview($contest);
            $page = ContestResource::getUrl('view', ['record' => $contest]);
            $works = fn (array $filters) => WorkResource::getUrl('index', ['filters' => ['contest' => ['value' => $contest->id]] + $filters]);

            if ($o->judgeCount() === 0) {
                $items[] = $this->item('danger', "{$contest->name}: no judges yet",
                    'Judges can only score once they are added to the contest.', $page, 'Add judges');
            }

            if ($contest->isJudgingOpen()) {
                $works_ = $o->workCount();
                $open = $o->unfinalizedScoreCount();
                $items[] = $this->item('warning', "{$contest->name}: judging until ".Contest::closesAt($contest->ceremony_date)?->format('j M'),
                    "{$o->scoreCount()} scores given for {$works_} ".($works_ === 1 ? 'work' : 'works').($open ? ", {$open} not finalized yet." : '.'), $page, 'Follow judging');
            }

            if (($n = $o->videoProblemCount()) > 0) {
                $items[] = $this->item('danger', "{$contest->name}: {$n} ".($n === 1 ? 'video won\'t' : 'videos won\'t').' play',
                    'Private, deleted, too long or not a video. Ask the participants for a working link.', $works(['video' => ['value' => 'problems']]), 'See the works');
            }

            if (($n = $o->possibleDuplicateCount()) > 0) {
                $items[] = $this->item('warning', "{$contest->name}: {$n} possible ".($n === 1 ? 'duplicate' : 'duplicates'),
                    'Same participant and title sent more than once. Keep one, delete the others.', $works(['duplicates' => ['value' => 'title']]), 'Check them');
            }
        }

        $messages = Contact::query()
            ->when(auth()->user()?->is_super_admin(), fn ($q) => $q->where('team_id', Tenant::id()))
            ->where('created_at', '>=', now()->subDays(7))->count();

        if ($messages > 0) {
            $items[] = $this->item('info', $messages === 1 ? '1 new message' : "{$messages} new messages",
                'Sent with the site\'s contact form in the last 7 days.', ContactResource::getUrl('index'), 'Read');
        }

        // Most urgent first
        $order = ['danger' => 0, 'warning' => 1, 'info' => 2];
        usort($items, fn ($a, $b) => $order[$a['level']] <=> $order[$b['level']]);

        return $items;
    }

    /** The next contest to prepare, when nothing is running. */
    public function nextStep(): ?array
    {
        $upcoming = Tenant::contests()->where('start_date', '>', now())->orderBy('start_date')->first();

        if ($upcoming) {
            return ['text' => "Next: {$upcoming->name} opens on ".$upcoming->start_date->format('j M Y').'.',
                'url' => ContestResource::getUrl('view', ['record' => $upcoming]), 'action' => 'Open it'];
        }

        return ['text' => 'No contest is planned. Create the next one, or duplicate last year\'s from its page.',
            'url' => ContestResource::getUrl('create'), 'action' => 'New contest'];
    }

    protected function item(string $level, string $title, string $text, ?string $url, ?string $action): array
    {
        return compact('level', 'title', 'text', 'url', 'action');
    }
}
