<?php

namespace App\Http\Controllers\Site;

use App\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Models\TagTranslation;
use App\Services\StoryQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;

/**
 * /{locale}/tag/{slug}: every visible story in $locale with one keyword, newest first, paginated like a section.
 * A tag is found by its slug in either language (a tag named only in Arabic still has a page in the English
 * edition); when the reader's language has its own slug, that is the one canonical address.
 */
class TagController extends Controller
{
    private const PER_PAGE = 12;

    public function __invoke(string $locale, string $slug): View|RedirectResponse
    {
        $locale = Locale::from($locale);

        $found = TagTranslation::query()
            ->where('slug', $slug)
            ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locale->value])
            ->with('tag.translations')
            ->first();

        abort_if($found === null, 404);

        $tag = $found->tag;
        $own = $tag->translations->firstWhere('locale', $locale);
        $canonicalSlug = $own->slug ?? $found->slug;

        // Collations are case/accent-insensitive, and the other language's slug also lands here: one address per page.
        if ($canonicalSlug !== $slug) {
            return redirect()->route('tag', ['locale' => $locale->value, 'slug' => $canonicalSlug], 301);
        }

        $stories = StoryQuery::newestFirst(
            StoryQuery::visible($locale, fn (Builder $shell) => $shell->whereHas('tags', fn (Builder $t) => $t->whereKey($tag->getKey()))),
        )->with(StoryQuery::RELATIONS)->paginate(self::PER_PAGE)->onEachSide(1);

        abort_if($stories->isEmpty() && $stories->currentPage() > 1, 404);

        $page = $stories->currentPage();
        $url = route('tag', ['locale' => $locale->value, 'slug' => $canonicalSlug]);
        $other = $tag->translations->firstWhere('locale', $locale->other());

        return view('site.tag', [
            'name' => $tag->nameIn($locale),
            'stories' => $stories,
            'canonical' => $page > 1 ? "{$url}?page={$page}" : $url,
            'alternateUrl' => $tag->urlIn($locale->other()),
            // A page in the reader's language only when the tag has a name in it; otherwise keep it out of search.
            'indexable' => $own !== null && $stories->isNotEmpty(),
        ]);
    }
}
