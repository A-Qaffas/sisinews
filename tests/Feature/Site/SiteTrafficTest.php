<?php

namespace Tests\Feature\Site;

use App\Enums\Locale;
use App\Models\User;
use App\Support\SiteDay;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Site\Concerns\MakesStories;
use Tests\TestCase;

/** App\Http\Middleware\CountSiteTraffic: page views and cookieless daily visitors. */
class SiteTrafficTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126.0 Safari/537.36';

    private const PHONE = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/126.0 Mobile Safari/537.36';

    /** @return array{page_views: int, visitors: int} */
    private function traffic(?Locale $locale = null): array
    {
        $query = DB::table('site_daily_traffic')->where('day', SiteDay::today());
        if ($locale !== null) {
            $query->where('locale', $locale->value);
        }

        return ['page_views' => (int) $query->clone()->sum('page_views'), 'visitors' => (int) $query->clone()->sum('visitors')];
    }

    private function visit(string $url, string $agent = self::BROWSER, string $ip = '198.51.100.7')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->get($url, ['User-Agent' => $agent]);
    }

    public function test_page_views_add_up_and_a_visitor_counts_once_a_day(): void
    {
        $story = $this->makeStory(Locale::En);

        $this->visit('/ar')->assertOk();
        $this->visit('/ar')->assertOk();
        $this->visit($story->url())->assertOk();
        $this->visit('/ar', ip: '203.0.113.9')->assertOk();
        $this->visit('/ar', agent: self::PHONE)->assertOk();

        $this->assertSame(['page_views' => 5, 'visitors' => 3], $this->traffic());
        $this->assertSame(['page_views' => 4, 'visitors' => 3], $this->traffic(Locale::Ar), 'a visitor belongs to the language of their first page');
        $this->assertSame(['page_views' => 1, 'visitors' => 0], $this->traffic(Locale::En));
        $this->assertSame(3, DB::table('site_daily_visitors')->count());
    }

    public function test_the_same_visitor_is_new_again_the_next_day(): void
    {
        $this->travelTo(now()->utc()->setTime(10, 0));
        $this->visit('/ar')->assertOk();
        $this->travel(1)->days();
        $this->visit('/ar')->assertOk();

        $this->assertSame(['page_views' => 1, 'visitors' => 1], $this->traffic());
        $this->assertSame(2, (int) DB::table('site_daily_traffic')->sum('visitors'));
        $hashes = DB::table('site_daily_visitors')->pluck('hash')->all();
        $this->assertCount(2, array_unique($hashes), 'the salt changes every day, so one person cannot be followed across days');
    }

    public function test_days_are_cairo_days(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05 22:30', 'UTC')); // 00:30 on the 6th in Cairo (UTC+2 in winter)
        $this->visit('/ar')->assertOk();

        $this->assertSame('2026-12-06', substr((string) DB::table('site_daily_traffic')->value('day'), 0, 10));
    }

    public function test_no_raw_ip_or_user_agent_is_stored_and_no_cookie_is_added(): void
    {
        $response = $this->visit('/ar', ip: '198.51.100.77');

        $stored = json_encode([DB::table('site_daily_visitors')->get(), DB::table('site_daily_traffic')->get()]);
        $this->assertStringNotContainsString('198.51.100.77', $stored);
        $this->assertStringNotContainsString('Chrome', $stored);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) DB::table('site_daily_visitors')->value('hash'));

        // The only cookies are the ones the site already set (session + CSRF); the counter adds none.
        $names = array_map(fn ($cookie) => $cookie->getName(), $response->headers->getCookies());
        $this->assertSame([], array_diff($names, [config('session.cookie'), 'XSRF-TOKEN']));
    }

    public function test_bots_head_requests_and_requests_without_a_user_agent_are_ignored(): void
    {
        $this->visit('/ar', agent: 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->assertOk();
        $this->visit('/ar', agent: 'facebookexternalhit/1.1 (preview)')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->call('GET', '/ar', server: ['HTTP_USER_AGENT' => ''])->assertOk();
        $this->withHeaders(['User-Agent' => self::BROWSER])->call('HEAD', '/ar')->assertOk();

        $this->assertSame(['page_views' => 0, 'visitors' => 0], $this->traffic());
    }

    public function test_only_successful_public_html_pages_count(): void
    {
        $this->visit('/')->assertRedirect();                  // root redirect
        $this->visit('/ar/news/999999-missing')->assertNotFound();
        $this->visit('/ar/feed.xml')->assertOk();              // a feed, not a page
        $this->visit('/sitemap.xml')->assertOk();              // outside the {locale} group
        $this->visit('/admin/login')->assertOk();              // staff panel

        $this->assertSame(['page_views' => 0, 'visitors' => 0], $this->traffic());
    }

    public function test_signed_in_staff_are_not_counted(): void
    {
        $this->actingAs(User::factory()->editor()->create());
        $this->visit('/ar')->assertOk();

        $this->assertSame(['page_views' => 0, 'visitors' => 0], $this->traffic());
    }

    public function test_a_database_failure_is_reported_but_the_page_still_renders(): void
    {
        Exceptions::fake();
        Schema::drop('site_daily_visitors');

        $this->visit('/ar')->assertOk();

        Exceptions::assertReportedCount(1);
    }
}
