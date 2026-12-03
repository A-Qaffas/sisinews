<?php

namespace Tests\Feature\Deploy;

use App\Models\Page;
use App\Models\PageTranslation;
use App\Support\HtmlSanitizer;
use Database\Seeders\PageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * deploy/one-off/2026-12-03-adsense-pages.php brings the privacy and about pages already in the production database up
 * to date for AdSense (PageSeeder never changes an existing page). database/pages/pages.json must carry the very same
 * text, so a fresh install and the updated live site say the same thing.
 */
class AdsensePagesOneOffTest extends TestCase
{
    use RefreshDatabase;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (! defined('SISI_ONE_OFF_LIBRARY_ONLY')) {
            define('SISI_ONE_OFF_LIBRARY_ONLY', true);
        }
        require_once dirname(__DIR__, 3).'/deploy/one-off/2026-12-03-adsense-pages.php';
    }

    private function seeded(string $slug, string $locale): string
    {
        $data = json_decode((string) file_get_contents(database_path('pages/pages.json')), true, flags: JSON_THROW_ON_ERROR);

        return collect($data['pages'])->firstWhere('slug', $slug)[$locale]['body'];
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function pages(): array
    {
        return [
            'privacy, English' => ['privacy', 'en'], 'privacy, Arabic' => ['privacy', 'ar'],
            'about, English' => ['about', 'en'], 'about, Arabic' => ['about', 'ar'],
        ];
    }

    #[DataProvider('pages')]
    public function test_pages_json_already_says_it_so_the_script_finds_nothing_to_change(string $slug, string $locale): void
    {
        $body = $this->seeded($slug, $locale);

        [$after, $notes] = sisi_adsense_pages_apply($body, $slug, $locale);

        $this->assertSame($body, $after);
        foreach ($notes as $note) {
            $this->assertStringContainsString('already there', $note);
        }
    }

    #[DataProvider('pages')]
    public function test_the_old_live_text_becomes_exactly_the_pages_json_text(string $slug, string $locale): void
    {
        $old = sisi_adsense_pages_undo($this->seeded($slug, $locale), $slug, $locale);
        $this->assertNotSame($this->seeded($slug, $locale), $old);

        [$after, $notes] = sisi_adsense_pages_apply($old, $slug, $locale);

        $this->assertSame($this->seeded($slug, $locale), $after);
        $this->assertStringNotContainsString('CHECK BY HAND', implode(' ', $notes));
    }

    public function test_the_privacy_text_discloses_what_adsense_requires(): void
    {
        // support.google.com/adsense/answer/1348695: vendors incl. Google use cookies based on prior visits; Google's
        // advertising cookies; opt-out at Ads Settings; opt-out of other vendors at aboutads.info.
        $en = $this->seeded('privacy', 'en');
        $this->assertStringContainsString('Third-party vendors, including Google, use cookies to serve ads based on your prior visits to this website or other websites.', $en);
        $this->assertStringContainsString('Google’s use of advertising cookies enables it and its partners to serve ads to you based on your visit to this site and/or other sites on the Internet.', $en);
        $this->assertStringContainsString('href="https://adssettings.google.com"', $en);
        $this->assertStringContainsString('href="https://www.aboutads.info/choices/"', $en);
        $this->assertStringNotContainsString('do not load advertising', $en);

        $ar = $this->seeded('privacy', 'ar');
        $this->assertStringContainsString('href="https://adssettings.google.com"', $ar);
        $this->assertStringContainsString('<h2>الإعلانات</h2>', $ar);

        $this->assertStringNotContainsString('<li>No advertising.</li>', $this->seeded('about', 'en'));
        $this->assertStringNotContainsString('<li>لا إعلانات.</li>', $this->seeded('about', 'ar'));
    }

    public function test_a_body_reflowed_by_the_panel_editor_is_still_updated_and_a_second_pass_changes_nothing(): void
    {
        $body = '<h2>What we do</h2><ul><li><p>All stories are free to read.</p></li><li><p>No   advertising.</p></li></ul>';

        [$after, $notes] = sisi_adsense_pages_apply($body, 'about', 'en');

        $this->assertStringNotContainsString('advertising', $after);
        $this->assertStringContainsString('All stories are free to read.', $after);
        $this->assertStringContainsString('removed', $notes[0]);
        $this->assertSame($after, sisi_adsense_pages_apply($after, 'about', 'en')[0]);
    }

    public function test_it_updates_the_stored_pages_through_the_model_and_a_second_run_changes_nothing(): void
    {
        (new PageSeeder)->setContainer($this->app)->__invoke();
        foreach (['privacy', 'about'] as $slug) {
            $page = Page::query()->where('slug', $slug)->firstOrFail();
            foreach (['en', 'ar'] as $locale) {
                $page->translations()->where('locale', $locale)->firstOrFail()->update(['body' => sisi_adsense_pages_undo($this->seeded($slug, $locale), $slug, $locale)]);
            }
        }
        $stored = fn (string $slug, string $locale): string => (string) PageTranslation::query()
            ->whereHas('page', fn ($q) => $q->where('slug', $slug))->where('locale', $locale)->value('body');
        $this->get('/en/page/privacy')->assertOk()->assertDontSee('adssettings.google.com');

        [$lines, $complete] = sisi_adsense_pages_run(write: false);
        $this->assertTrue($complete);
        $this->assertStringContainsString('dry run', $lines[0]);
        $this->assertStringNotContainsString('adssettings', $stored('privacy', 'en'), 'a dry run writes nothing');

        [$lines, $complete] = sisi_adsense_pages_run(write: true);
        $this->assertTrue($complete);
        $this->assertCount(4, $lines);
        foreach ($lines as $line) {
            $this->assertStringEndsWith('Saved.', $line);
        }
        foreach (['privacy', 'about'] as $slug) {
            foreach (['en', 'ar'] as $locale) {
                $this->assertSame(HtmlSanitizer::clean($this->seeded($slug, $locale)), $stored($slug, $locale), "{$slug} {$locale}: the same text as a fresh install");
            }
        }
        $this->get('/en/page/privacy')->assertOk()->assertSee('adssettings.google.com');

        [$lines, $complete] = sisi_adsense_pages_run(write: true);
        $this->assertTrue($complete);
        foreach ($lines as $line) {
            $this->assertStringEndsWith('Nothing to change.', $line);
        }
    }

    public function test_the_contact_page_comes_with_the_deploy_and_is_in_the_footer(): void
    {
        (new PageSeeder)->setContainer($this->app)->__invoke();

        $this->assertTrue(Page::query()->where('slug', 'contact')->where('show_in_footer', true)->exists());
        $this->get('/ar/page/contact')->assertOk()->assertSee('اتصل بنا');
        $this->get('/en/page/contact')->assertOk()->assertSee('Contact us');
        $this->get('/en/page/privacy')->assertOk()->assertSee('/en/page/contact', false);
    }
}
