<?php

namespace App\Http\Controllers\Site;

use App\Enums\Locale;
use App\Models\ArticleTranslation;
use App\Services\SiteTraffic;
use App\Services\ViewCounter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /{locale}/seen: a public page was opened in a real browser. The page's script sends it once the page is
 * visible (resources/js/reader-count.js), with the story's translation id on a story page. It counts the page view
 * and the daily visitor (App\Services\SiteTraffic) and the story read (App\Services\ViewCounter).
 *
 * It stays behind Laravel's CSRF check (the script returns the XSRF-TOKEN cookie), so a client must have opened a
 * page and kept its cookies. Nothing is answered: a refused or failed count must never disturb the reader.
 */
class SeenController
{
    public function __invoke(Request $request, SiteTraffic $traffic, ViewCounter $views): Response
    {
        $locale = Locale::tryFrom((string) $request->route('locale')) ?? Locale::default();
        $traffic->record($request, $locale);

        $id = filter_var($request->input('story'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $story = $id === false ? null : ArticleTranslation::query()->where('locale', $locale->value)->find($id);
        if ($story !== null) {
            $views->record($story, $request);
        }

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
