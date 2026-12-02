<?php

/*
 * One-off for the 2026-12-02 update (the site's own social pages as icons in the footer and the top bar).
 *
 * Sets the two addresses the owner gave on 2026-12-02; the other networks stay empty (no icon):
 *   social_facebook   https://www.facebook.com/si.news
 *   social_instagram  https://www.instagram.com/si_si_news
 *
 * Run it AFTER deploying the update (App\Support\SocialProfiles must exist). It writes to the production database, so
 * only with the owner's go-ahead. From the project folder in Git Bash:
 *
 *   ssh wxr46gn9f7ld@92.205.88.46 'cd ~/sisi.news && DRY_RUN=1 php' < deploy/one-off/2026-12-02-social-links.php   # report only
 *   ssh wxr46gn9f7ld@92.205.88.46 'cd ~/sisi.news && php' < deploy/one-off/2026-12-02-social-links.php             # write
 *
 * Safe to run again: an address is written only while that setting is empty, so one an admin has since typed in
 * Site settings is never overwritten. It saves through SiteSettings, so the icons show on the next page.
 */

use App\Services\SiteSettings;
use App\Support\SocialProfiles;
use Illuminate\Contracts\Console\Kernel;

if (! is_file('vendor/autoload.php') || ! is_file('bootstrap/app.php')) {
    fwrite(STDERR, "Run this from the application folder (cd ~/sisi.news).\n");
    exit(1);
}

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$write = in_array(getenv('DRY_RUN'), [false, '', '0'], true);

if (! class_exists(SocialProfiles::class) || ! method_exists(SocialProfiles::class, 'key')) {
    echo "CHECK BY HAND: this server does not run the 2026-12-02 update yet. Nothing was changed.\n";
    exit(1);
}

$settings = app(SiteSettings::class);

foreach (['facebook' => 'https://www.facebook.com/si.news', 'instagram' => 'https://www.instagram.com/si_si_news'] as $network => $url) {
    $key = SocialProfiles::key($network);
    $current = $settings->get($key);

    if ($current !== null) {
        echo "{$key}: already set to \"{$current}\", left as it is.\n";

        continue;
    }

    if ($write) {
        $settings->set($key, $url);
    }
    echo "{$key}: set to \"{$url}\".".($write ? ' Saved.' : ' (dry run, not saved)')."\n";
}
