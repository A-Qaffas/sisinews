<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\ManageSiteSettings;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Ads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** Site settings > Advertising (App\Filament\Support\AdvertisingSettings). */
class AdvertisingSettingsTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // A private folder for the public disk: Storage::fake() shares one folder between test processes.
        $root = sys_get_temp_dir().'/sisi-news-tests/'.bin2hex(random_bytes(6));
        Storage::set('public', Storage::build(['driver' => 'local', 'root' => $root, 'url' => '/storage']));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));
    }

    public function test_the_section_is_there_and_every_slot_starts_off(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin/site-settings')->assertOk()->assertSee('Advertising')->assertSee('AdSense publisher ID');

        Livewire::test(ManageSiteSettings::class)->assertFormSet(array_fill_keys(
            array_map(fn (string $slot) => Ads::key($slot, 'mode'), array_keys(Ads::SLOTS)),
            'off',
        ));

        foreach (array_keys(Ads::SLOTS) as $slot) {
            $this->assertNull(Ads::slot($slot));
        }
    }

    public function test_an_admin_sets_the_publisher_id_and_an_adsense_unit(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([
                Ads::PUBLISHER_ID => ' ca-pub-1234567890123456 ',
                Ads::PARAGRAPH => 4,
                Ads::key('article_end', 'mode') => 'adsense',
                Ads::key('article_end', 'unit') => '9876543210',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = app(SiteSettings::class);
        $this->assertSame('pub-1234567890123456', $settings->get(Ads::PUBLISHER_ID));
        $this->assertSame('4', $settings->get(Ads::PARAGRAPH));
        $this->assertSame(4, Ads::paragraph());
        $this->assertSame(['kind' => 'adsense', 'slot' => 'article_end', 'client' => 'ca-pub-1234567890123456', 'unit' => '9876543210'], Ads::slot('article_end'));
    }

    public function test_bad_ids_are_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([
                Ads::PUBLISHER_ID => 'pub-12"><script>',
                Ads::key('sidebar', 'mode') => 'adsense',
                Ads::key('sidebar', 'unit') => 'abc',
            ])
            ->call('save')
            ->assertHasFormErrors([Ads::PUBLISHER_ID, Ads::key('sidebar', 'unit')]);

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([Ads::key('sidebar', 'mode') => 'adsense'])
            ->call('save')
            ->assertHasFormErrors([Ads::key('sidebar', 'unit') => 'required']);

        $this->assertNull(app(SiteSettings::class)->get(Ads::key('sidebar', 'mode')));
    }

    public function test_an_admin_uploads_a_house_banner_and_its_size_is_kept(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([
                Ads::key('home_middle', 'mode') => 'house',
                Ads::key('home_middle', 'image') => UploadedFile::fake()->image('silka.png', 970, 250),
                Ads::key('home_middle', 'link') => 'https://silka-group.com/',
                Ads::key('home_middle', 'alt') => 'Silka Group',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $slot = Ads::slot('home_middle');
        $this->assertSame('house', $slot['kind']);
        $this->assertSame([970, 250], [$slot['width'], $slot['height']]);
        $this->assertSame('https://silka-group.com/', $slot['link']);
        $this->assertStringStartsWith('ads/', app(SiteSettings::class)->get(Ads::key('home_middle', 'image')));
        $this->assertTrue(Storage::disk('public')->exists(app(SiteSettings::class)->get(Ads::key('home_middle', 'image'))));

        // Switching the slot off keeps the banner for later, and shows nothing.
        Livewire::test(ManageSiteSettings::class)
            ->fillForm([Ads::key('home_middle', 'mode') => 'off'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull(Ads::slot('home_middle'));
        $this->assertSame('https://silka-group.com/', app(SiteSettings::class)->get(Ads::key('home_middle', 'link')));
    }

    public function test_a_house_banner_link_must_be_a_web_address(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([
                Ads::key('sidebar', 'mode') => 'house',
                Ads::key('sidebar', 'image') => UploadedFile::fake()->image('b.png', 600, 500),
                Ads::key('sidebar', 'link') => 'javascript:alert(1)',
            ])
            ->call('save')
            ->assertHasFormErrors([Ads::key('sidebar', 'link')]);
    }
}
