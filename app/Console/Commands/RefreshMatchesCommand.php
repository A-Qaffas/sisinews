<?php

namespace App\Console\Commands;

use App\Services\MatchFeed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Refreshes the home page's matches card. Scheduled in routes/console.php; pages never fetch anything. */
#[Signature('sisi:matches
    {--live : Only the leagues with a match being played now (no request when there is none)}')]
#[Description('Fetch football fixtures and scores of Egyptian teams for the home page matches card')]
class RefreshMatchesCommand extends Command
{
    public function handle(MatchFeed $feed): int
    {
        $failed = $this->option('live') ? $feed->refreshLive() : $feed->refreshAll();

        if ($failed !== []) {
            $this->warn('Matches: failed for '.implode(', ', $failed).'; their last known matches stay (see storage/logs).');

            return self::FAILURE;
        }

        $this->info('Matches: updated.');

        return self::SUCCESS;
    }
}
