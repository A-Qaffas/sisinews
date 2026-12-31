<?php

namespace Tests\Feature\Site;

use App\Models\ArticleTranslation;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Ads;
use App\Support\Html\InlineSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Google AdSense and house banners on the public site: /ads.txt, the loader, the slots (App\Support\Ads). */
class AdsTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLISHER = 'pub-1234567890123456';

    private function body(int $paragraphs): string
    {
        return implode("\n", array_map(fn (int $i) => "<p>Paragraph {$i}.</p>", range(1, $paragraphs)));
    }

    private function story(int $paragraphs = 6): ArticleTranslation
    {
        return ArticleTranslation::factory()->published()->arabic()->create(['body' => $this->body($paragraphs)]);
    }

    private function slot(string $slot, string $mode, array $fields = []): void
    {
        $settings = app(SiteSettings::class);
        $settings->set(Ads::key($slot, 'mode'), $mode);
        foreach ($fields as $field => $value) {
            $settings->set(Ads::key($slot, $field), $value);
        }
    }

    // --- ads.txt ------------------------------------------------------------------------------

    public function test_ads_txt_names_the_configured_publisher_as_a_direct_seller(): void
    {
        config(['site.adsense.publisher_id' => self::PUBLISHER]);

        $response = $this->get('/ads.txt')->assertOk();

        $this->assertSame("google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\n", $response->getContent());
        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
    }

    public function test_ads_txt_is_404_without_a_publisher_id_or_with_an_invalid_one(): void
    {
        config(['site.adsense.publisher_id' => '']);
        $this->get('/ads.txt')->assertNotFound();

        config(['site.adsense.publisher_id' => 'pub-12<script>']);
        $this->get('/ads.txt')->assertNotFound();
    }

    public function test_the_admins_publisher_id_wins_over_the_server_one_in_any_spelling(): void
    {
        config(['site.adsense.publisher_id' => self::PUBLISHER]);
        app(SiteSettings::class)->set(Ads::PUBLISHER_ID, 'ca-pub-9999999999999999');

        $this->assertStringContainsString('pub-9999999999999999, DIRECT', $this->get('/ads.txt')->getContent());
        $this->assertSame('ca-pub-9999999999999999', Ads::client());
        $this->assertSame('pub-1234567890', Ads::normalisePublisherId('1234567890'));
        $this->assertNull(Ads::normalisePublisherId('pub-abc'));
    }

    public function test_the_shipped_default_is_the_publisher_id_that_went_live_on_2026_11_16(): void
    {
        $previous = getenv('ADSENSE_PUBLISHER_ID');

        try {
            putenv('ADSENSE_PUBLISHER_ID');
            unset($_ENV['ADSENSE_PUBLISHER_ID'], $_SERVER['ADSENSE_PUBLISHER_ID']);
            $config = require config_path('site.php');
            $this->assertSame('pub-6879600053373131', $config['adsense']['publisher_id']);
        } finally {
            if ($previous !== false) {
                putenv("ADSENSE_PUBLISHER_ID={$previous}");
                $_ENV['ADSENSE_PUBLISHER_ID'] = $_SERVER['ADSENSE_PUBLISHER_ID'] = $previous;
            }
        }
    }

    public function test_robots_txt_does_not_keep_adsense_out_and_no_static_ads_txt_shadows_the_route(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringNotContainsString('Mediapartners-Google', $robots);
        $this->assertMatchesRegularExpression('/^User-agent: \*\s*\nAllow: \/\s*$/m', $robots);
        // Only the refused crawlers' group (19 Dec 2026) may shut the whole site.
        $this->assertDoesNotMatchRegularExpression('/^Disallow: \/\s*$/m', explode("\n\n", str_replace("\r", '', $robots))[0]);
        $this->assertFileDoesNotExist(public_path('ads.txt'));
    }

    // --- slots ----------------------------------------------------------------------------------

    public function test_every_slot_is_off_by_default_and_leaves_no_trace(): void
    {
        config(['site.adsense.publisher_id' => self::PUBLISHER]);
        $story = $this->story();

        foreach (['/ar', $story->url()] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('ad-slot', $html, $url);
            $this->assertStringNotContainsString('<ins', $html, $url);
            // The loader still verifies the site and can serve Auto ads, if the owner turns them on in AdSense.
            $this->assertStringContainsString('adsbygoogle.js?client=ca-'.self::PUBLISHER, $html, $url);
        }
    }

    public function test_an_adsense_slot_renders_a_labelled_unit_in_the_story(): void
    {
        config(['site.adsense.publisher_id' => self::PUBLISHER]);
        $this->slot('article_inline', 'adsense', ['unit' => '1234567890']);
        $this->slot('article_end', 'adsense', ['unit' => '2234567890']);

        $html = $this->get($this->story(6)->url())->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, '<ins class="adsbygoogle"'));
        $this->assertStringContainsString('data-ad-client="ca-'.self::PUBLISHER.'" data-ad-slot="1234567890"', $html);
        $this->assertStringContainsString('aria-label="إعلان"', $html);
        $this->assertStringContainsString('<p class="ad-slot__label">إعلان</p>', $html);
        // After the third paragraph (the default), inside the text, before the fourth.
        $this->assertMatchesRegularExpression('#<p>Paragraph 3\.</p>\s*<aside class="ad-slot ad-slot--adsense ad-slot--article-inline"[^>]*>.*?</aside>\s*<p>Paragraph 4\.</p>#s', $html);
    }

    public function test_an_adsense_slot_needs_a_publisher_id_and_a_valid_unit(): void
    {
        $this->slot('article_end', 'adsense', ['unit' => '1234567890']);
        config(['site.adsense.publisher_id' => '']);
        $this->assertStringNotContainsString('ad-slot', $this->get($this->story()->url())->getContent());

        config(['site.adsense.publisher_id' => self::PUBLISHER]);
        app(SiteSettings::class)->set(Ads::key('article_end', 'unit'), '12"><script>');
        $this->assertNull(Ads::slot('article_end'));
    }

    public function test_a_short_story_gets_no_ad_inside_its_text(): void
    {
        config(['site.adsense.publisher_id' => self::PUBLISHER]);
        $this->slot('article_inline', 'adsense', ['unit' => '1234567890']);
        app(SiteSettings::class)->set(Ads::PARAGRAPH, '2');

        $this->assertStringNotContainsString('ad-slot', $this->get($this->story(2)->url())->getContent());
        $this->assertMatchesRegularExpression('#<p>Paragraph 2\.</p>\s*<aside class="ad-slot#', $this->get($this->story(3)->url())->getContent());
    }

    public function test_a_house_banner_is_a_labelled_sponsored_link_with_its_size_reserved(): void
    {
        $this->slot('home_middle', 'house', ['image' => 'ads/silka.webp', 'link' => 'https://silka-group.com/', 'alt' => 'Silka', 'size' => '970x250']);
        $this->story();

        $html = $this->get('/ar')->assertOk()->getContent();

        $this->assertStringContainsString('<a class="ad-slot__house" href="https://silka-group.com/" rel="sponsored noopener" target="_blank">', $html);
        $this->assertMatchesRegularExpression('#<img src="[^"]*/storage/ads/silka\.webp" alt="Silka"\s+width="970" height="250"#', $html);
        $this->assertStringContainsString('<p class="ad-slot__label">إعلان</p>', $html);

        ArticleTranslation::factory()->published()->create(); // English by default
        $this->assertStringContainsString('<p class="ad-slot__label">Advertisement</p>', $this->get('/en')->assertOk()->getContent());
    }

    public function test_a_house_banner_refuses_a_picture_from_elsewhere_or_a_script_link(): void
    {
        $this->slot('sidebar', 'house', ['image' => 'https://evil.example/x.png', 'link' => 'https://silka-group.com/']);
        $this->assertNull(Ads::slot('sidebar'));

        $this->slot('sidebar', 'house', ['image' => 'ads/../../.env', 'link' => 'https://silka-group.com/']);
        $this->assertNull(Ads::slot('sidebar'));

        $this->slot('sidebar', 'house', ['image' => 'ads/x.png', 'link' => 'javascript:alert(1)']);
        $this->assertNull(Ads::slot('sidebar'));
    }

    public function test_no_slot_on_an_empty_home_page_or_a_preview(): void
    {
        $this->slot('home_middle', 'house', ['image' => 'ads/silka.webp', 'link' => 'https://silka-group.com/']);
        $this->slot('article_end', 'house', ['image' => 'ads/silka.webp', 'link' => 'https://silka-group.com/']);

        $this->assertStringNotContainsString('ad-slot', $this->get('/en')->assertOk()->getContent(), 'no English story yet');

        $draft = ArticleTranslation::factory()->arabic()->create(['body' => $this->body(6)]);
        $this->actingAs(User::factory()->admin()->create());
        $this->assertStringNotContainsString('ad-slot', $this->get($draft->url())->assertOk()->getContent());
    }

    // --- InlineSlot ----------------------------------------------------------------------------

    public function test_inline_slot_counts_only_paragraphs_that_stand_on_their_own(): void
    {
        $html = '<p>1</p><blockquote><p>q1</p><p>q2</p></blockquote><table><tr><td><p>t</p></td></tr></table><p>2</p><ul><li><p>l</p></li></ul><p>3</p>';

        $this->assertSame('<p>1</p><blockquote><p>q1</p><p>q2</p></blockquote><table><tr><td><p>t</p></td></tr></table><p>2</p>'."\nAD\n".'<ul><li><p>l</p></li></ul><p>3</p>', InlineSlot::afterParagraph($html, 2, 'AD'));
        $this->assertSame($html, InlineSlot::afterParagraph($html, 3, 'AD'), 'never after the last paragraph');
        $this->assertSame($html, InlineSlot::afterParagraph($html, 2, ''), 'an empty slot changes nothing');
        $this->assertSame('', InlineSlot::afterParagraph('', 1, 'AD'));
    }
}
