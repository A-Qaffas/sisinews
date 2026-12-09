<?php

namespace App\Http\Middleware;

use App\Models\ArticleTranslation;
use App\Services\ViewCounter;
use App\Support\Ads;
use App\Support\Html\ReaderVideos;
use App\Support\PageCache;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the public reading pages (home, section, tag, story, writer, static page, live) to anonymous readers from
 * App\Support\PageCache. Runs inside the {locale} group, after the session and inside CountSiteTraffic, so page views,
 * daily visitors and story reads are still counted for cached pages.
 *
 * What differs per reader is put back on every hit: the CSRF token of the newsletter form and the CSP nonce are
 * stored as placeholders; the request attributes SecurityHeaders reads (AdSense loader, story video hosts) are stored
 * with the page. Not cached / not served from cache: signed-in staff (previews, drafts), a request carrying flashed
 * data (newsletter message, form errors, old input), query strings other than ?page= and ?g= (tracking tags such as
 * ?fbclid= are ignored), non-GET methods, and
 * any response that is not a 200 HTML page or says no-store.
 */
class CachePublicPages
{
    private const ROUTES = ['home', 'category', 'tag', 'article', 'writer', 'page', 'live'];

    /** Pagination (sections, tags, writers) and the live page's governorate filter. */
    private const QUERY_KEYS = ['page', 'g'];

    /**
     * Click ids and campaign tags that social sites and newsletters append (Facebook adds ?fbclid=<unique> to every
     * shared link). The pages never print the query string, so they are left out of the cache key: otherwise each
     * reader coming from a share would miss the cache, which is exactly the spike the cache is for.
     */
    private const TRACKING_KEYS = '/^(utm_[a-z_]+|fbclid|gclid|gbraid|wbraid|dclid|msclkid|igshid|ttclid|twclid|mibextid|_gl|mc_cid|mc_eid)$/i';

    private const CSRF_PLACEHOLDER = '@@sisi-page-cache-csrf@@';

    private const NONCE_PLACEHOLDER = '@@sisi-page-cache-nonce@@';

    private const ATTRIBUTES = [Ads::LOADED_ATTRIBUTE, ReaderVideos::FRAME_HOSTS];

    public function __construct(private readonly ViewCounter $views) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = $this->cacheKey($request);
        if ($key === null) {
            return $next($request);
        }

        $entry = PageCache::read($key);
        if ($entry !== null && PageCache::isFresh($entry)) {
            return $this->serve($request, $entry, 'HIT');
        }

        $lock = PageCache::tryLock($key);
        if ($lock === null && $entry !== null && PageCache::isServableStale($entry)) {
            // Another request is rebuilding this page right now.
            return $this->serve($request, $entry, 'STALE');
        }

        try {
            $generation = PageCache::generation();
            $response = $next($request);
            if ($this->storable($request, $response)) {
                PageCache::write($key, $this->entry($request, $response, $generation));
            }
            $response->headers->set('X-Page-Cache', 'MISS');

            return $response;
        } finally {
            PageCache::unlock($lock);
        }
    }

    private function cacheKey(Request $request): ?string
    {
        if (! PageCache::enabled() || ! $request->isMethod('GET') || ! $request->routeIs(...self::ROUTES)) {
            return null;
        }

        if ($request->user() !== null || $this->hasFlashedData($request)) {
            return null;
        }

        $query = array_filter($request->query(), fn ($name) => ! preg_match(self::TRACKING_KEYS, (string) $name), ARRAY_FILTER_USE_KEY);
        foreach ($query as $name => $value) {
            if (! in_array($name, self::QUERY_KEYS, true) || ! is_string($value) || strlen($value) > 64) {
                return null;
            }
        }
        ksort($query);

        return $request->getSchemeAndHttpHost().$request->getPathInfo().($query === [] ? '' : '?'.http_build_query($query));
    }

    private function hasFlashedData(Request $request): bool
    {
        if (! $request->hasSession()) {
            return true;
        }

        $session = $request->session();

        return $session->has('errors') || $session->has('_old_input') || $session->has('newsletter_status')
            || $session->get('_flash.old', []) !== [] || $session->get('_flash.new', []) !== [];
    }

    private function storable(Request $request, Response $response): bool
    {
        return $response->getStatusCode() === 200
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && ! str_contains((string) $response->headers->get('Cache-Control'), 'no-store')
            && $response->headers->get('X-Robots-Tag') === null
            && is_string($response->getContent())
            && $request->user() === null;
    }

    /** @return array<string, mixed> */
    private function entry(Request $request, Response $response, string $generation): array
    {
        $body = (string) $response->getContent();
        $token = $request->hasSession() ? (string) $request->session()->token() : '';
        if ($token !== '') {
            $body = str_replace($token, self::CSRF_PLACEHOLDER, $body);
        }
        $nonce = Vite::cspNonce();
        if (is_string($nonce) && $nonce !== '') {
            $body = str_replace($nonce, self::NONCE_PLACEHOLDER, $body);
        }

        $attributes = [];
        foreach (self::ATTRIBUTES as $name) {
            if ($request->attributes->has($name)) {
                $attributes[$name] = $request->attributes->get($name);
            }
        }

        $translation = $request->routeIs('article') ? $request->attributes->get(ViewCounter::TRANSLATION_ATTRIBUTE) : null;

        return [
            'body' => $body,
            'content_type' => (string) $response->headers->get('Content-Type'),
            'attributes' => $attributes,
            'translation_id' => is_int($translation) ? $translation : null,
            'created' => now()->getTimestamp(),
            'generation' => $generation,
        ];
    }

    /** @param  array<string, mixed>  $entry */
    private function serve(Request $request, array $entry, string $state): Response
    {
        foreach ((array) $entry['attributes'] as $name => $value) {
            $request->attributes->set($name, $value);
        }

        // The story page counts a read in its controller; a cached story must count it here instead.
        if (is_int($entry['translation_id'] ?? null) && ($translation = ArticleTranslation::query()->find($entry['translation_id'])) !== null) {
            $this->views->record($translation, $request);
        }

        $body = str_replace(
            [self::CSRF_PLACEHOLDER, self::NONCE_PLACEHOLDER],
            [(string) $request->session()->token(), (string) Vite::cspNonce()],
            (string) $entry['body'],
        );

        return response($body, 200, [
            'Content-Type' => (string) $entry['content_type'],
            'X-Page-Cache' => $state,
        ]);
    }
}
