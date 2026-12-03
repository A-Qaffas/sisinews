<?php

namespace App\Support\Html;

use App\Enums\VideoProvider;
use App\Support\Video\VideoBlocks;

/**
 * For readers, each video placeholder in a story body (see VideoBlocks) becomes the click-to-play player of
 * resources/views/components/site/story-video.blade.php. Runs on display, on HTML HtmlSanitizer already cleaned;
 * the provider and ref are read and validated again here, and every address comes from VideoProvider's templates.
 */
final class ReaderVideos
{
    /** Request attribute the story page fills with the player hosts its videos need (read by SecurityHeaders). */
    public const FRAME_HOSTS = 'csp.story-frame-hosts';

    public static function apply(?string $html, string $title): string
    {
        return VideoBlocks::map((string) $html, fn (?array $video): string => $video === null ? '' : view('components.site.story-video', [
            'provider' => $video[0],
            'ref' => $video[1],
            'title' => $title,
        ])->render());
    }

    /** @return list<string> the iframe hosts of the videos in $html (none for an X card), each once */
    public static function frameHosts(?string $html): array
    {
        $hosts = array_map(fn (VideoProvider $provider) => $provider->frameHost(), VideoBlocks::providers((string) $html));

        return array_values(array_unique(array_filter($hosts)));
    }
}
