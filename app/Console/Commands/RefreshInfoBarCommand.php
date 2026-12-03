<?php

namespace App\Console\Commands;

use App\Services\InfoBarFeeds;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Refreshes the top info bar's outside values (Cairo weather, the dollar in pounds, gold from Masrawy). Scheduled in routes/console.php;
 * pages never fetch anything. A failure keeps the last good value and exits with FAILURE so the scheduler's output
 * shows it; the warning is in storage/logs.
 */
#[Signature('sisi:info-bar
    {--only= : "weather", "rate" or "gold"; all three when left out}')]
#[Description('Fetch Cairo weather (MET Norway), the USD/EGP rate (open.er-api.com) and gold prices (masrawy.com) for the top info bar')]
class RefreshInfoBarCommand extends Command
{
    public function handle(InfoBarFeeds $feeds): int
    {
        $only = $this->option('only');
        if ($only !== null && ! in_array($only, ['weather', 'rate', 'gold'], true)) {
            $this->error('--only must be "weather", "rate" or "gold".');

            return self::INVALID;
        }

        $ok = true;
        if ($only === null || $only === 'weather') {
            $ok = $this->report('Weather', $feeds->refreshWeather()) && $ok;
        }
        if ($only === null || $only === 'rate') {
            $ok = $this->report('Exchange rate', $feeds->refreshRate()) && $ok;
        }
        if ($only === null || $only === 'gold') {
            $ok = $this->report('Gold', $feeds->refreshGold()) && $ok;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function report(string $what, bool $ok): bool
    {
        $ok ? $this->info("{$what}: updated.") : $this->warn("{$what}: failed; the last good value stays (see storage/logs).");

        return $ok;
    }
}
