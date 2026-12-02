<?php

namespace Tests\Feature\Admin;

use App\Enums\Locale;
use App\Filament\Pages\ManageSiteSettings;
use App\Models\SiteSetting;
use App\Models\Tag;
use App\Models\TagTranslation;
use App\Models\User;
use App\Services\SiteSettings;
use App\Services\TopEvent;
use App\Support\SocialProfiles;
use Livewire\Livewire;

/** Site settings beyond the masthead: the top-event banner and the site's own social pages. */
class SiteSettingsExtrasTest extends AdminTestCase
{
    private function tag(): Tag
    {
        $tag = Tag::query()->create();
        TagTranslation::query()->create(['tag_id' => $tag->id, 'locale' => 'ar', 'name' => 'كأس العالم', 'slug' => 'كأس-العالم']);
        TagTranslation::query()->create(['tag_id' => $tag->id, 'locale' => 'en', 'name' => 'World Cup', 'slug' => 'world-cup']);

        return $tag;
    }

    public function test_an_admin_turns_on_the_top_event_with_a_tag_and_titles(): void
    {
        $tag = $this->tag();
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin/site-settings')->assertOk()->assertSee('Top event')->assertSee('Social pages');

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([
                TopEvent::ENABLED => true,
                TopEvent::TAG => $tag->id,
                TopEvent::titleKey(Locale::Ar) => '  مونديال 2026 ',
                TopEvent::titleKey(Locale::En) => 'World Cup 2026',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = app(SiteSettings::class);
        $this->assertSame('1', $settings->get(TopEvent::ENABLED));
        $this->assertSame((string) $tag->id, $settings->get(TopEvent::TAG));
        $this->assertSame('مونديال 2026', $settings->get(TopEvent::titleKey(Locale::Ar)));

        Livewire::test(ManageSiteSettings::class)
            ->assertFormSet([TopEvent::ENABLED => true, TopEvent::TAG => (string) $tag->id])
            ->fillForm([TopEvent::ENABLED => false])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull(app(SiteSettings::class)->get(TopEvent::ENABLED));
    }

    public function test_turning_it_on_needs_an_existing_tag(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([TopEvent::ENABLED => true])
            ->call('save')
            ->assertHasFormErrors([TopEvent::TAG => 'required']);

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([TopEvent::ENABLED => true, TopEvent::TAG => 999999])
            ->call('save')
            ->assertHasFormErrors([TopEvent::TAG]);

        $this->assertNull(app(SiteSettings::class)->get(TopEvent::ENABLED));
    }

    public function test_social_addresses_are_saved_and_must_be_web_addresses(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([SocialProfiles::key('facebook') => 'javascript:alert(1)'])
            ->call('save')
            ->assertHasFormErrors([SocialProfiles::key('facebook')]);

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([
                SocialProfiles::key('facebook') => 'https://www.facebook.com/sisinews',
                SocialProfiles::key('telegram') => 'https://t.me/sisinews',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('https://t.me/sisinews', app(SiteSettings::class)->get(SocialProfiles::key('telegram')));
        // Settings left empty leave no rows behind.
        $this->assertFalse(SiteSetting::query()->where('key', SocialProfiles::key('youtube'))->exists());
    }
}
