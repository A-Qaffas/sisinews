<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Ads;
use Illuminate\Http\Response;

/**
 * /ads.txt (IAB Authorized Digital Sellers): the one line that names the site's AdSense account as a seller, built
 * from the configured publisher id (App\Support\Ads). Without a publisher id it answers 404, so a stale or empty
 * file never declares a seller that is not ours. It replaces the static public/ads.txt of 2026-11-16.
 */
class AdsTxtController extends Controller
{
    public function __invoke(): Response
    {
        $body = Ads::adsTxt();
        abort_if($body === null, 404);

        return response($body, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
