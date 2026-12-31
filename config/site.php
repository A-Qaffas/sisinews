<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Brand
    |--------------------------------------------------------------------------
    | The wordmark is Latin ("sisi.news") in both languages, so the name is the
    | same until the owner decides on a separate Arabic masthead.
    */
    'name' => [
        'ar' => 'sisi.news',
        'en' => 'sisi.news',
    ],

    'tagline' => [
        'ar' => 'مصر في بؤرة الضوء',
        'en' => 'Egypt in Focus',
    ],

    'theme_color' => '#162938',

    /*
     * The first full Cairo day on which visitors and reads were counted by the page's own script (App\Http\Controllers\Site\SeenController).
     * Earlier numbers included crawlers posing as browsers, so the dashboard does not compare across this day. Empty = no such day.
     */
    'real_readers_since' => env('SITE_REAL_READERS_SINCE', '2027-01-02'),

    /**
     * Whole-page cache for anonymous readers (App\Support\PageCache, App\Http\Middleware\CachePublicPages).
     * ttl: seconds a page is served without a rebuild (an editor's save shows at once anyway; this bounds Most Read,
     * the info bar and scheduled publications). stale: seconds an old copy may still go to other readers while one
     * request rebuilds it. Off in the test suite (phpunit.xml).
     */
    'page_cache' => [
        'enabled' => (bool) env('PAGE_CACHE', true),
        'ttl' => (int) env('PAGE_CACHE_TTL', 120),
        'stale' => 600,
        'path' => storage_path('framework/page-cache'),
    ],

    /**
     * Sections shown in the header bar (computers and tablets), in the panel's order; the rest wait under "More", as
     * Egyptian news sites do. Phones list every section in the menu panel.
     */
    'nav_sections_in_bar' => 6,

    /**
     * TEMPORARY for the Google AdSense re-review (Dec 2026, see deploy/README.md "AdSense review settings").
     * index_english=false: English pages carry noindex and leave both sitemaps (machine translations count as
     * low-value content). nav_min_stories: a section with fewer visible stories in that language stays out of the
     * header/footer navigation (its page still works). Revert in .env: SITE_INDEX_ENGLISH=true, SITE_NAV_MIN_STORIES=0.
     */
    'index_english' => (bool) env('SITE_INDEX_ENGLISH', false),
    'nav_min_stories' => (int) env('SITE_NAV_MIN_STORIES', 10),

    /**
     * The staff panel's language for anyone who has not picked one (the user menu and the profile page switch it).
     * Arabic: most of the newsroom does not read English. The test suite runs the panel in English (phpunit.xml).
     */
    'admin_locale' => env('ADMIN_LOCALE', 'ar'),

    /** Default share image (the current logo on the cream field) for pages without a hero image. */
    'og_image' => 'brand/og-default.png',

    /** Reader-facing dates are shown in Cairo time; the database stays in UTC. */
    'timezone' => 'Africa/Cairo',

    /*
    |--------------------------------------------------------------------------
    | Social profiles and contact
    |--------------------------------------------------------------------------
    | The defaults for the site's own social pages. An admin sets the real
    | addresses in Site settings, which win over these; an account with no
    | address anywhere shows no icon (App\Support\SocialProfiles).
    */
    'social' => [
        'facebook' => env('SITE_SOCIAL_FACEBOOK'),
        'x' => env('SITE_SOCIAL_X'),
        'instagram' => env('SITE_SOCIAL_INSTAGRAM'),
        'youtube' => env('SITE_SOCIAL_YOUTUBE'),
        'telegram' => env('SITE_SOCIAL_TELEGRAM'),
    ],

    'contact' => [
        'email' => env('SITE_CONTACT_EMAIL'),
        'phone' => env('SITE_CONTACT_PHONE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Google AdSense
    |--------------------------------------------------------------------------
    | The publisher id (pub-…). It was hard-coded in the layout and public/ads.txt
    | when AdSense was added on 2026-11-16; that id stays the default so a deploy
    | changes nothing. An admin's value in Site settings wins over this one; an
    | empty ADSENSE_PUBLISHER_ID= turns AdSense off (no loader, /ads.txt 404).
    | App\Support\Ads holds the rules.
    */
    'adsense' => [
        'publisher_id' => env('ADSENSE_PUBLISHER_ID', 'pub-6879600053373131'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Public cache lifetimes (seconds)
    |--------------------------------------------------------------------------
    | Short on purpose: readers see a new story within a minute, while the
    | shared host runs each expensive query at most once per window. 0 disables.
    */
    'cache' => [
        'home' => 60,
        // Breaking-news bar: also dropped whenever a flag or a status changes, and the end time is re-checked on every page.
        'breaking' => 60,
        'navigation' => 60,
        // Most Read (site and dashboard share the ranking, App\Services\ReadRanking).
        'most_read' => 300,
        // Dashboard readership numbers, charts and the 7/30-day lists.
        'analytics' => 300,
        // Live-now strip and the nav dot: short so a broadcast that ended stops showing as live within a minute.
        'live' => 30,
        // Site settings (masthead names): dropped on every save, so this long lifetime is only a safety net.
        'settings' => 86400,
    ],

];
