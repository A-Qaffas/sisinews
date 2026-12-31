<?php

namespace Tests\Feature\Site;

use App\Enums\Locale;
use App\Models\User;
use App\Support\PageCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Feature\Site\Concerns\MakesStories;
use Tests\Feature\Site\Concerns\OpensPagesInABrowser;
use Tests\TestCase;

class PageCacheTest extends TestCase
{
    use MakesStories, OpensPagesInABrowser, RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/126.0 Mobile Safari/537.36';

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = storage_path('framework/testing/page-cache-'.bin2hex(random_bytes(4)));
        config(['site.page_cache' => ['enabled' => true, 'ttl' => 120, 'stale' => 600, 'path' => $this->directory]]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function read(string $url, string $ip = '10.0.0.1')
    {
        // A new reader each time: no session carried over from the previous request.
        $this->flushSession();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->get($url, ['User-Agent' => self::BROWSER]);
    }

    public function test_the_second_anonymous_read_is_served_from_the_cache(): void
    {
        $story = $this->makeStory(Locale::En, attributes: ['title' => 'Cached headline']);

        $this->read($story->url())->assertOk()->assertHeader('X-Page-Cache', 'MISS')->assertSee('Cached headline');
        $this->read($story->url())->assertOk()->assertHeader('X-Page-Cache', 'HIT')->assertSee('Cached headline');
        $this->read(route('home', ['locale' => 'en']))->assertHeader('X-Page-Cache', 'MISS');
        $this->read(route('home', ['locale' => 'en']))->assertHeader('X-Page-Cache', 'HIT');
    }

    public function test_readers_coming_from_a_facebook_share_get_the_cached_page(): void
    {
        $story = $this->makeStory(Locale::En);
        $this->read($story->url());

        $this->read($story->url().'?fbclid=IwAR'.bin2hex(random_bytes(8)))->assertHeader('X-Page-Cache', 'HIT');
        $this->read($story->url().'?utm_source=facebook&utm_medium=social')->assertHeader('X-Page-Cache', 'HIT');
    }

    public function test_a_cached_story_still_counts_reads_and_page_views(): void
    {
        $story = $this->makeStory(Locale::En);

        $this->runPageScript($this->read($story->url(), '10.0.0.1'), self::BROWSER);
        $this->runPageScript($this->read($story->url(), '10.0.0.2')->assertHeader('X-Page-Cache', 'HIT'), self::BROWSER);

        $this->assertSame(2, (int) DB::table('article_hourly_views')->where('article_translation_id', $story->id)->sum('views'));
        $this->assertSame(2, (int) DB::table('site_daily_traffic')->sum('page_views'));
        $this->assertSame(2, (int) DB::table('site_daily_traffic')->sum('visitors'));
    }

    public function test_each_reader_gets_their_own_csrf_token_and_csp_nonce(): void
    {
        $story = $this->makeStory(Locale::En);
        $this->read($story->url());

        $response = $this->read($story->url())->assertHeader('X-Page-Cache', 'HIT');
        $html = $response->getContent();

        $this->assertStringNotContainsString('@@sisi-page-cache', $html);
        $this->assertStringContainsString('name="_token" value="'.session()->token().'"', $html);
        preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $nonce);
        $this->assertNotEmpty($nonce[1] ?? null);
        $this->assertStringContainsString('nonce="'.$nonce[1].'"', $html);
    }

    public function test_an_edit_shows_at_once(): void
    {
        $story = $this->makeStory(Locale::En, attributes: ['title' => 'Old headline']);
        $this->read($story->url());
        $this->read($story->url())->assertSee('Old headline');

        $story->forceFill(['title' => 'New headline'])->save();

        $this->read($story->url())->assertHeader('X-Page-Cache', 'MISS')->assertSee('New headline')->assertDontSee('Old headline');
    }

    public function test_pages_expire_after_the_ttl(): void
    {
        $story = $this->makeStory(Locale::En);
        $this->read($story->url());

        $this->travel(121)->seconds();

        $this->read($story->url())->assertHeader('X-Page-Cache', 'MISS');
    }

    public function test_staff_flashed_data_other_queries_and_search_bypass_the_cache(): void
    {
        $story = $this->makeStory(Locale::En);
        $this->read($story->url());

        $this->actingAs(User::factory()->create())->get($story->url())->assertHeaderMissing('X-Page-Cache');
        $this->app['auth']->forgetGuards();

        $this->flushSession();
        $this->withSession(['newsletter_status' => 'Thanks'])->get($story->url(), ['User-Agent' => self::BROWSER])
            ->assertHeaderMissing('X-Page-Cache')->assertSee('Thanks');

        $this->read($story->url().'?q=other')->assertHeaderMissing('X-Page-Cache');
        $this->read(route('search', ['locale' => 'en', 'q' => 'x']))->assertHeaderMissing('X-Page-Cache');
    }

    public function test_a_missing_page_is_never_cached(): void
    {
        $this->read('/en/news/999999-nothing')->assertNotFound();
        $this->read('/en/news/999999-nothing')->assertNotFound()->assertHeader('X-Page-Cache', 'MISS');
    }

    public function test_prune_deletes_pages_nobody_asked_for(): void
    {
        $story = $this->makeStory(Locale::En);
        $this->read($story->url());
        $this->assertNotEmpty(glob($this->directory.'/*.page'));

        Artisan::call('sisi:prune-page-cache');
        $this->assertNotEmpty(glob($this->directory.'/*.page'), 'a fresh page is kept');

        Artisan::call('sisi:prune-page-cache', ['--all' => true]);
        $this->assertEmpty(glob($this->directory.'/*.page'));
    }

    public function test_off_when_disabled(): void
    {
        config(['site.page_cache.enabled' => false]);
        $story = $this->makeStory(Locale::En);

        $this->read($story->url())->assertHeaderMissing('X-Page-Cache');
        $this->assertFalse(PageCache::enabled());
    }
}
