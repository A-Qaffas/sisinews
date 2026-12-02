<?php

namespace App\View\Components\Site;

use App\Enums\Locale;
use App\Models\ArticleTranslation;
use App\Services\BreakingNews;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * The breaking-news bar pinned to the bottom of every public page (owner, 2026-12-02; replaced the moving ticker).
 * One fixed-colour line, never animated, shown only while an editor's breaking flag runs (App\Services\BreakingNews).
 * The reader may close it for the rest of the visit; a different story, or the same one flagged again, opens it again.
 */
class BreakingBar extends Component
{
    public ?ArticleTranslation $story;

    public function __construct(public Locale $locale, public bool $minimal = false)
    {
        // Error pages render without touching the database.
        $this->story = $minimal ? null : app(BreakingNews::class)->current($locale);
    }

    public function shouldRender(): bool
    {
        return $this->story !== null;
    }

    /** What a closed bar remembers (sessionStorage): this story and this flag, so a new flag shows again. */
    public function dismissKey(): string
    {
        return $this->story->getKey().':'.$this->story->breaking_until->getTimestamp();
    }

    public function render(): View
    {
        return view('components.site.breaking-bar');
    }
}
