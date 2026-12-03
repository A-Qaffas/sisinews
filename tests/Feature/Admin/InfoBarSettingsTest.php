<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\ManageSiteSettings;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\InfoBar;
use App\Services\SiteSettings;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/** Site settings > Top info bar: on/off, gold prices with their time, a dollar rate typed by hand. */
class InfoBarSettingsTest extends AdminTestCase
{
    public function test_the_bar_is_on_by_default_and_an_admin_can_switch_it_off_and_on(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin/site-settings')->assertOk()->assertSee('Top info bar');
        $this->assertTrue(app(InfoBar::class)->enabled());

        Livewire::test(ManageSiteSettings::class)
            ->assertFormSet([InfoBar::ENABLED => true])
            ->fillForm([InfoBar::ENABLED => false])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('0', app(SiteSettings::class)->get(InfoBar::ENABLED));
        $this->assertFalse(app(InfoBar::class)->enabled());

        Livewire::test(ManageSiteSettings::class)
            ->assertFormSet([InfoBar::ENABLED => false])
            ->fillForm([InfoBar::ENABLED => true])
            ->call('save');
        $this->assertTrue(app(InfoBar::class)->enabled());
    }

    public function test_saving_a_changed_gold_price_stamps_its_time(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:30', 'Africa/Cairo'));

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([InfoBar::GOLD['21'] => '3650', InfoBar::GOLD['24'] => '4171.50'])
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = app(SiteSettings::class);
        $this->assertSame('3650', $settings->get(InfoBar::GOLD['21']));
        $this->assertSame('4171.5', $settings->get(InfoBar::GOLD['24']));
        $stamp = $settings->get(InfoBar::GOLD_UPDATED);
        $this->assertTrue(CarbonImmutable::parse($stamp)->equalTo(now()));

        // Saving again without a price change (say, a social address) keeps the time.
        $this->travel(2)->hours();
        Livewire::test(ManageSiteSettings::class)->call('save')->assertHasNoFormErrors();
        $this->assertSame($stamp, app(SiteSettings::class)->get(InfoBar::GOLD_UPDATED));

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([InfoBar::GOLD['21'] => '3700'])
            ->call('save');
        $this->assertNotSame($stamp, app(SiteSettings::class)->get(InfoBar::GOLD_UPDATED));
    }

    public function test_prices_must_be_positive_numbers(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([InfoBar::GOLD['21'] => '-5', InfoBar::USD_OVERRIDE => '5000'])
            ->call('save')
            ->assertHasFormErrors([InfoBar::GOLD['21'], InfoBar::USD_OVERRIDE]);

        $this->assertNull(app(SiteSettings::class)->get(InfoBar::GOLD['21']));
    }

    public function test_the_dollar_override_is_stored_with_its_time_and_cleared_when_emptied(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([InfoBar::USD_OVERRIDE => '50.25'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('50.25', app(SiteSettings::class)->get(InfoBar::USD_OVERRIDE));
        $this->assertNotNull(app(SiteSettings::class)->get(InfoBar::USD_OVERRIDE_UPDATED));

        Livewire::test(ManageSiteSettings::class)
            ->fillForm([InfoBar::USD_OVERRIDE => null])
            ->call('save');
        $this->assertNull(app(SiteSettings::class)->get(InfoBar::USD_OVERRIDE));
        $this->assertNull(app(SiteSettings::class)->get(InfoBar::USD_OVERRIDE_UPDATED));
    }

    public function test_an_untouched_section_leaves_no_rows(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageSiteSettings::class)->call('save')->assertHasNoFormErrors();

        $this->assertFalse(SiteSetting::query()->whereIn('key', [InfoBar::ENABLED, ...array_values(InfoBar::GOLD), InfoBar::GOLD_UPDATED, InfoBar::USD_OVERRIDE])->exists());
    }
}
