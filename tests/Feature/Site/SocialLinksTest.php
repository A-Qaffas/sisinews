<?php

namespace Tests\Feature\Site;

use App\Services\SiteSettings;
use App\Support\SocialProfiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Site\Services\MakesStories;
use Tests\TestCase;

/** The site's own social pages (not the share buttons): footer icons and a compact row in the header's top bar. */
class SocialLinksTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disableSiteCache();
        config(['site.social' => ['facebook' => null, 'x' => null, 'instagram' => null, 'youtube' => null, 'telegram' => null]]);
    }

    public function test_no_address_no_icons(): void
    {
        $this->get('/ar')->assertOk()->assertDontSee('class="social-icons', false)->assertDontSee(__('layout.footer.follow', [], 'ar'));
    }

    public function test_addresses_set_in_the_panel_show_as_icons_in_the_footer_and_the_top_bar(): void
    {
        $settings = app(SiteSettings::class);
        $settings->set(SocialProfiles::key('facebook'), 'https://www.facebook.com/sisinews');
        $settings->set(SocialProfiles::key('telegram'), 'https://t.me/sisinews');

        $html = $this->get('/en')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'href="https://www.facebook.com/sisinews"'), 'footer and top bar');
        $this->assertSame(2, substr_count($html, 'href="https://t.me/sisinews"'));
        $this->assertStringContainsString('<span class="sr-only">Our Telegram page</span>', $html);
        $this->assertStringNotContainsString('social-icon--youtube', $html);
        $this->assertStringContainsString('class="social-icons social-icons--sm hidden sm:flex"', $html);
    }

    public function test_the_panel_wins_over_the_env_default_and_bad_addresses_are_dropped(): void
    {
        config(['site.social.youtube' => 'https://youtube.com/@from-env', 'site.social.x' => 'https://x.com/from-env']);
        $settings = app(SiteSettings::class);
        $settings->set(SocialProfiles::key('youtube'), 'https://youtube.com/@from-panel');
        $settings->set(SocialProfiles::key('facebook'), 'javascript:alert(1)');

        $this->assertSame([
            'X' => 'https://x.com/from-env',
            'YouTube' => 'https://youtube.com/@from-panel',
        ], SocialProfiles::links());
    }

    public function test_error_pages_render_without_them(): void
    {
        app(SiteSettings::class)->set(SocialProfiles::key('x'), 'https://x.com/sisinews');

        $this->get('/ar/no-such-page')->assertNotFound()->assertDontSee('https://x.com/sisinews');
    }
}
