<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Models\Media;
use App\Support\Media\HeroImages;
use App\Support\Media\MediaLibrary;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Fills the picture library from what is already on the site, once after the deploy that created it (and safely
 * again at any time: it only adds rows and fills blank captions, never changes an edited one, and never moves,
 * renames or deletes a file).
 *
 * 1. Every story (not deleted): its hero image and the pictures in its text, captioned with the picture's caption
 *    in the story or else the story's headline, with the story's keywords as search words.
 * 2. Every other picture in the articles folder (variants skipped), without a caption.
 * 3. The 480 px WebP thumbnail the library grid shows, for each picture that lacks one (hero images mostly have it
 *    already). This is the slow part on the shared server, hence --max-thumbnails to spread it over several runs.
 */
#[Signature('sisi:media-backfill
    {--dry-run : Report what would be added, change nothing}
    {--max-thumbnails= : Make at most this many missing thumbnails in this run (0: none; default: all)}')]
#[Description('Add the pictures already used by stories or stored in the articles folder to the picture library')]
class BackfillMediaLibraryCommand extends Command
{
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $counts = ['added' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0];
        $seen = [];

        $this->line($dryRun ? 'Dry run: nothing is written.' : 'Filling the picture library.');

        Article::query()
            ->with(['translations', 'tags.translations'])
            ->chunkById(100, function ($articles) use ($dryRun, &$counts, &$seen): void {
                foreach ($articles as $article) {
                    foreach (MediaLibrary::registerArticle($article, null, $dryRun, thumbnails: false) as $path => $status) {
                        if (! isset($seen[$path])) {
                            $counts[$status]++;
                        }
                        $seen[$path] = true;
                    }
                }
            });

        $this->line(sprintf('From stories: %d new, %d with captions filled in, %d already complete, %d missing or not a picture.',
            $counts['added'], $counts['updated'], $counts['unchanged'], $counts['skipped']));

        $folder = ['added' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0];
        foreach (Storage::disk(MediaLibrary::DISK)->allFiles(MediaLibrary::DIRECTORY) as $path) {
            if (isset($seen[$path]) || ! MediaLibrary::isLibraryPath($path)) {
                continue;
            }
            $seen[$path] = true;
            $folder[MediaLibrary::register($path, dryRun: $dryRun, thumbnail: false)]++;
        }

        $this->line(sprintf('From the %s folder: %d new, %d already in the library.',
            MediaLibrary::DIRECTORY, $folder['added'], $folder['unchanged'] + $folder['updated']));

        $this->thumbnails($dryRun, $seen);

        if (! $dryRun) {
            $this->info('The library holds '.Media::query()->count().' pictures.');
        }

        return self::SUCCESS;
    }

    /** @param  array<string, true>  $seen  paths found in this run (a dry run has no rows yet to read them from) */
    private function thumbnails(bool $dryRun, array $seen): void
    {
        $max = $this->option('max-thumbnails');
        $max = $max === null || $max === '' ? PHP_INT_MAX : max(0, (int) $max);
        $paths = $dryRun ? array_keys($seen) : null;

        $missing = 0;
        $made = 0;
        $check = function (string $path) use ($dryRun, $max, &$missing, &$made): void {
            if (! MediaLibrary::isLibraryPath($path) || ! Storage::disk(MediaLibrary::DISK)->exists($path) || MediaLibrary::hasThumb($path)) {
                return;
            }
            $missing++;
            if (! $dryRun && $made < $max) {
                HeroImages::process($path, ['thumb']);
                $made += MediaLibrary::hasThumb($path) ? 1 : 0;
            }
        };

        if ($paths !== null) {
            array_map($check, $paths);
        } else {
            Media::query()->select(['id', 'path'])->chunkById(500, function ($rows) use ($check): void {
                foreach ($rows as $row) {
                    $check($row->path);
                }
            });
        }

        $this->line($dryRun
            ? "Thumbnails: {$missing} to make."
            : "Thumbnails: {$missing} were missing, {$made} made".($made < $missing ? ' (run again for the rest; a picture that cannot be read is logged in storage/logs and shown full size)' : '').'.');
    }
}
