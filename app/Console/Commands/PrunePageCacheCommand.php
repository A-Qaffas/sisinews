<?php

namespace App\Console\Commands;

use App\Support\PageCache;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Keeps the page cache's file count small (scheduled hourly in routes/console.php): a page nobody asked for in the
 * last hour is deleted and rebuilt on its next visit. The hosting account has a file-count limit.
 */
#[Signature('sisi:prune-page-cache {--all : Delete every cached page now}')]
#[Description('Delete cached pages not refreshed in the last hour')]
class PrunePageCacheCommand extends Command
{
    public const KEEP_SECONDS = 3600;

    public function handle(): int
    {
        $deleted = PageCache::prune($this->option('all') ? -1 : self::KEEP_SECONDS);

        $this->info("Deleted {$deleted} cached page files.");

        return self::SUCCESS;
    }
}
