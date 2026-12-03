<?php

namespace Tests\Feature\Site;

use App\Services\InfoBar;
use App\Services\InfoBarFeeds;
use App\Services\SiteSettings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Site\Services\MakesStories;
use Tests\TestCase;

/** The top info bar (newsroom, 2026-12-03): weather, dollar and gold above the masthead; prayer times on the home page. */
class InfoBarTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disableSiteCache();
        // 3 Dec 2026, 13:00 in Cairo: Asr (14:36) is next.
        $this->travelTo(CarbonImmutable::parse('2026-12-03 13:00', 'Africa/Cairo'));
        // Pages never fetch anything: any outgoing request during a page fails the test.
        Http::preventStrayRequests();
    }

    private function settings(): SiteSettings
    {
        return app(SiteSettings::class);
    }

    private function storeFeeds(string $fetchedAt = '2026-12-03 12:37'): void
    {
        $at = CarbonImmutable::parse($fetchedAt, 'Africa/Cairo')->toIso8601String();
        $this->settings()->set(InfoBar::WEATHER, json_encode(['temperature' => 22.6, 'symbol' => 'partlycloudy_day', 'valid_at' => $at, 'fetched_at' => $at]));
        $this->settings()->set(InfoBar::RATE, json_encode(['rate' => 49.5231, 'updated_at' => $at, 'fetched_at' => $at]));
    }

    private function topbar(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match('/<div class="topbar on-dark">(.*?)<\/header>/s', $html, $m);

        return $m[1] ?? '';
    }

    private function prayerCard(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match('/<section class="prayer-card"(.*?)<\/section>/s', $html, $m);

        return $m[1] ?? '';
    }

    public function test_the_bar_shows_weather_and_the_dollar_on_every_page_but_no_prayer_times(): void
    {
        $this->storeFeeds();
        $story = $this->story(['title' => 'A story']);

        foreach (['/ar', $story->url()] as $url) {
            $bar = $this->topbar($url);
            $this->assertStringContainsString('23°', $bar);
            $this->assertStringContainsString('القاهرة: غائم جزئيًا', $bar);
            $this->assertStringContainsString('49.52 ج.م', $bar);
            $this->assertStringNotContainsString('العصر', $bar);
            $this->assertStringNotContainsString('data-popover', $bar);
        }

        $bar = $this->topbar('/en');
        $this->assertStringContainsString('EGP 49.52', $bar);
        $this->assertStringNotContainsString('Asr', $bar);
        // ExchangeRate-API's attribution, required by its terms.
        $this->get('/en')->assertSee('Rates By Exchange Rate API')->assertSee(InfoBar::ATTRIBUTION_URL, false);
    }

    public function test_stale_or_missing_values_hide_their_item_only(): void
    {
        $this->storeFeeds('2026-11-28 10:00');

        $bar = $this->topbar('/ar');
        $this->assertStringNotContainsString('°', $bar);
        $this->assertStringNotContainsString('ج.م', $bar);
        $this->assertStringContainsString('<time datetime="2026-12-03">', $bar);
        $this->get('/ar')->assertDontSee('Rates By Exchange Rate API');
    }

    public function test_gold_shows_with_its_time_until_it_is_three_days_old(): void
    {
        $this->settings()->set(InfoBar::GOLD['21'], '3650');
        $this->settings()->set(InfoBar::GOLD['24'], '4170');
        $this->settings()->set(InfoBar::GOLD_UPDATED, CarbonImmutable::parse('2026-12-03 10:30', 'Africa/Cairo')->toIso8601String());

        $bar = $this->topbar('/ar');
        $this->assertStringContainsString('ذهب عيار 21', $bar);
        $this->assertStringContainsString('3,650 ج.م', $bar);
        $this->assertStringContainsString('(10:30)', $bar);
        $this->assertStringContainsString('عيار 24: 4,170 ج.م', $bar, 'all karats in the tooltip');
        $this->assertStringNotContainsString('مصراوي', $bar);

        $this->travelTo(CarbonImmutable::parse('2026-12-06 11:00', 'Africa/Cairo'));
        $this->assertStringNotContainsString('3,650', $this->topbar('/ar'));
    }

    public function test_a_dollar_rate_typed_by_hand_wins_and_needs_no_attribution(): void
    {
        $this->storeFeeds();
        $this->settings()->set(InfoBar::USD_OVERRIDE, '50.1');
        $this->settings()->set(InfoBar::USD_OVERRIDE_UPDATED, now()->toIso8601String());

        $this->assertStringContainsString('50.10 ج.م', $this->topbar('/ar'));
        $this->get('/ar')->assertDontSee('Rates By Exchange Rate API');
    }

    public function test_switched_off_the_bar_keeps_only_the_date_and_language_link(): void
    {
        $this->storeFeeds();
        $this->settings()->set(InfoBar::ENABLED, '0');

        $bar = $this->topbar('/ar');
        $this->assertStringNotContainsString('class="infobar', $bar);
        $this->assertSame('', $this->prayerCard('/ar'));
        $this->assertStringNotContainsString('23°', $bar);
        $this->assertStringContainsString('<time datetime="2026-12-03">', $bar);
        $this->assertStringContainsString('lang-switch', $bar);
    }

    public function test_the_weather_feed_sends_its_user_agent_and_stores_the_current_hour(): void
    {
        Http::fake([
            'api.met.no/*' => Http::response(['properties' => ['timeseries' => [
                ['time' => '2026-12-03T10:00:00Z', 'data' => ['instant' => ['details' => ['air_temperature' => 21.4]], 'next_1_hours' => ['summary' => ['symbol_code' => 'clearsky_day']]]],
                ['time' => '2026-12-03T11:00:00Z', 'data' => ['instant' => ['details' => ['air_temperature' => 22.8]], 'next_1_hours' => ['summary' => ['symbol_code' => 'lightrain']]]],
                ['time' => '2026-12-03T12:00:00Z', 'data' => ['instant' => ['details' => ['air_temperature' => 24.0]], 'next_1_hours' => ['summary' => ['symbol_code' => 'fair_day']]]],
            ]]]),
            'open.er-api.com/*' => Http::response(['result' => 'success', 'time_last_update_unix' => 1764720000, 'rates' => ['EGP' => 49.61, 'EUR' => 0.9]]),
            'www.masrawy.com/*' => Http::response(file_get_contents(base_path('tests/fixtures/info-bar/masrawy-gold.html'))),
        ]);

        $this->artisan('sisi:info-bar')->assertSuccessful();

        Http::assertSent(fn ($request) => str_starts_with($request->url(), InfoBarFeeds::WEATHER_URL)
            && $request->header('User-Agent') === ['sisi.news/1.0 (+https://sisi.news)']
            && $request['lat'] == 30.0444 && $request['lon'] == 31.2357);
        $weather = json_decode($this->settings()->get(InfoBar::WEATHER), true);
        // 13:00 Cairo = 11:00 UTC.
        $this->assertSame(22.8, $weather['temperature']);
        $this->assertSame('lightrain', $weather['symbol']);
        $this->assertSame(49.61, json_decode($this->settings()->get(InfoBar::RATE), true)['rate']);

        $bar = $this->topbar('/en');
        $this->assertStringContainsString('23°', $bar);
        $this->assertStringContainsString('Cairo: rain', $bar);
        $this->assertStringContainsString('EGP 49.61', $bar);
    }

    public function test_a_failed_fetch_keeps_the_last_good_value_and_logs_a_warning(): void
    {
        $this->storeFeeds();
        $before = [$this->settings()->get(InfoBar::WEATHER), $this->settings()->get(InfoBar::RATE)];
        Http::fake([
            'api.met.no/*' => Http::response('Service unavailable', 503),
            'open.er-api.com/*' => Http::response(['result' => 'error', 'error-type' => 'quota-reached']),
            'www.masrawy.com/*' => Http::response('Service unavailable', 503),
        ]);
        Log::spy();

        $this->artisan('sisi:info-bar')->assertFailed();

        $this->assertSame($before, [$this->settings()->get(InfoBar::WEATHER), $this->settings()->get(InfoBar::RATE)]);
        Log::shouldHaveReceived('warning')->times(3);
    }

    public function test_an_unreasonable_rate_is_refused(): void
    {
        Http::fake(['open.er-api.com/*' => Http::response(['result' => 'success', 'rates' => ['EGP' => 0.02]])]);
        Log::spy();

        $this->artisan('sisi:info-bar --only=rate')->assertFailed();

        $this->assertNull($this->settings()->get(InfoBar::RATE));
    }

    public function test_the_feeds_are_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($event) => [$event->expression, $event->command]);

        $this->assertTrue($events->contains(fn ($e) => $e[0] === '7,37 * * * *' && str_contains($e[1], 'sisi:info-bar --only=weather')));
        $this->assertTrue($events->contains(fn ($e) => $e[0] === '13 */4 * * *' && str_contains($e[1], 'sisi:info-bar --only=rate')));
        $this->assertTrue($events->contains(fn ($e) => $e[0] === '3,33 * * * *' && str_contains($e[1], 'sisi:info-bar --only=gold')));
    }

    public function test_the_home_page_shows_all_five_prayer_times_with_the_next_one_marked(): void
    {
        $this->story(['title' => 'First']);
        $this->story(['title' => 'Second']);

        $card = $this->prayerCard('/ar');
        $this->assertStringContainsString('مواقيت الصلاة — القاهرة', $card);
        $this->assertStringContainsString('1448', $card, 'Hijri year');
        foreach (['الفجر', 'الظهر', 'العصر', 'المغرب', 'العشاء'] as $prayer) {
            $this->assertStringContainsString($prayer, $card);
        }
        $this->assertMatchesRegularExpression('/<li class="is-next">\s*<span class="prayer-card__name">العصر<\/span>\s*<time[^>]*>2:36 م<\/time>/u', $card);
        $this->assertSame(1, substr_count($card, 'is-next'));
        $this->assertStringContainsString('الهيئة المصرية العامة للمساحة', $card);

        // Story pages have no card.
        $this->assertSame('', $this->prayerCard($this->story(['title' => 'Third'])->url()));

        // After Isha: tomorrow's times, Fajr next.
        $this->travelTo(CarbonImmutable::parse('2026-12-03 21:00', 'Africa/Cairo'));
        $card = $this->prayerCard('/ar');
        $this->assertStringContainsString('غدًا', $card);
        $this->assertMatchesRegularExpression('/<li class="is-next">\s*<span class="prayer-card__name">الفجر<\/span>\s*<time datetime="2026-12-04T/u', $card);
    }

    public function test_gold_is_read_from_masrawys_json_ld(): void
    {
        Http::fake(['www.masrawy.com/*' => Http::response(file_get_contents(base_path('tests/fixtures/info-bar/masrawy-gold.html')))]);

        $this->artisan('sisi:info-bar --only=gold')->expectsOutput('Gold: updated.')->assertSuccessful();

        Http::assertSent(fn ($request) => $request->url() === InfoBarFeeds::GOLD_URL
            && $request->header('User-Agent') === ['Mozilla/5.0 (compatible; sisi.news/1.0; +https://sisi.news)']);
        Http::assertSentCount(1);
        $stored = json_decode($this->settings()->get(InfoBar::GOLD_AUTO), true);
        $this->assertEquals([21 => 5815, 24 => 6645, 18 => 4985], array_intersect_key($stored, array_flip([21, 24, 18])));
        $this->assertArrayNotHasKey(14, $stored);
        $this->assertEquals(46520, $stored['pound']);

        $bar = $this->topbar('/ar');
        $this->assertStringContainsString('ذهب عيار 21', $bar);
        $this->assertStringContainsString('5,815 ج.م', $bar);
        $this->assertStringContainsString('(13:00)', $bar, 'the fetch time');
        $this->assertStringContainsString('مصراوي', $bar);
        $this->assertStringContainsString('عيار 24: 6,645 ج.م', $bar);
        $this->assertStringContainsString('الجنيه الذهب', $bar);
        $this->assertStringContainsString('46,520 ج.م', $bar);
        $this->assertLessThan(strpos($bar, 'ذهب عيار 21'), strpos($bar, '°'), 'the weather sits beside the date, before gold');
        $this->assertStringContainsString('Gold 21K', $this->topbar('/en'));

        // A day without a successful fetch and the automatic price goes.
        $this->travelTo(CarbonImmutable::parse('2026-12-04 13:30', 'Africa/Cairo'));
        $this->assertStringNotContainsString('5,815', $this->topbar('/ar'));
    }

    public function test_typed_gold_prices_win_over_the_automatic_ones(): void
    {
        $this->settings()->set(InfoBar::GOLD_AUTO, json_encode(['21' => 5815, '24' => 6645, 'fetched_at' => now()->toIso8601String()]));
        $this->settings()->set(InfoBar::GOLD['21'], '5800');
        $this->settings()->set(InfoBar::GOLD_UPDATED, CarbonImmutable::parse('2026-12-03 10:30', 'Africa/Cairo')->toIso8601String());

        $bar = $this->topbar('/ar');
        $this->assertStringContainsString('5,800 ج.م', $bar);
        $this->assertStringNotContainsString('5,815', $bar);

        // Once the typed price is too old, the automatic one shows again.
        $this->travelTo(CarbonImmutable::parse('2026-12-06 11:00', 'Africa/Cairo'));
        $this->settings()->set(InfoBar::GOLD_AUTO, json_encode(['21' => 5900, 'fetched_at' => now()->toIso8601String()]));
        $this->assertStringContainsString('5,900 ج.م', $this->topbar('/ar'));
    }

    /** @return array<string, array{string}> */
    public static function badGoldPages(): array
    {
        $item = fn (string $name, string $price, string $currency = 'EGP') => '<script type="application/ld+json">'
            .json_encode(['@type' => 'ItemList', 'itemListElement' => [['@type' => 'ListItem', 'item' => ['@type' => 'UnitPriceSpecification', 'name' => $name, 'price' => $price, 'priceCurrency' => $currency]]]], JSON_UNESCAPED_UNICODE)
            .'</script>';

        return [
            'no JSON-LD (only the HTML table)' => ['<table><tr><td>عيار 21</td><td>5815</td></tr></table>'],
            'price out of range' => [$item('سعر الذهب عيار 21', '58.15')],
            'wrong currency' => [$item('سعر الذهب عيار 21', '5815', 'USD')],
            'no 21 carat' => [$item('سعر الذهب عيار 24', '6645')],
            'broken JSON' => ['<script type="application/ld+json">{"@type":"UnitPriceSpecification",</script>'],
        ];
    }

    #[DataProvider('badGoldPages')]
    public function test_a_gold_page_without_a_sane_price_keeps_the_last_good_value(string $body): void
    {
        $before = json_encode(['21' => 5700, 'fetched_at' => now()->subHour()->toIso8601String()]);
        $this->settings()->set(InfoBar::GOLD_AUTO, $before);
        Http::fake(['www.masrawy.com/*' => Http::response($body)]);
        Log::spy();

        $this->artisan('sisi:info-bar --only=gold')->assertFailed();

        $this->assertSame($before, $this->settings()->get(InfoBar::GOLD_AUTO));
        Log::shouldHaveReceived('warning')->once();
        $this->assertStringContainsString('5,700 ج.م', $this->topbar('/ar'));
    }

    public function test_an_unreachable_gold_page_logs_a_warning(): void
    {
        Http::fake(['www.masrawy.com/*' => Http::response('Forbidden', 403)]);
        Log::spy();

        $this->artisan('sisi:info-bar --only=gold')->assertFailed();

        $this->assertNull($this->settings()->get(InfoBar::GOLD_AUTO));
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_symbol_codes_map_to_icons(): void
    {
        $this->assertSame('clear-night', InfoBar::icon('clearsky_night'));
        $this->assertSame('partly', InfoBar::icon('fair_day'));
        $this->assertSame('thunder', InfoBar::icon('rainshowersandthunder_day'));
        $this->assertSame('snow', InfoBar::icon('lightsleet'));
        $this->assertSame('fog', InfoBar::icon('fog'));
        $this->assertSame('clear', InfoBar::icon(''));
    }
}
