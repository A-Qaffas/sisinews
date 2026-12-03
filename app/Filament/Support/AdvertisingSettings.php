<?php

namespace App\Filament\Support;

use App\Services\SiteSettings;
use App\Support\Ads;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The "Advertising" part of Site > Site settings (ManageSiteSettings): the AdSense publisher id, and per ad slot
 * off / AdSense unit / house banner. Kept here so the settings page only calls section(), fill() and save().
 * The rules themselves (what a slot shows, ads.txt, the CSP) live in App\Support\Ads.
 */
final class AdvertisingSettings
{
    public static function section(): Section
    {
        return Section::make(__('Advertising'))
            ->description(__('Google AdSense and the site\'s own banners. Every slot is off until you choose what it shows; a slot that is off shows nothing at all. Ads appear only on the home page, story pages, section pages and writer pages, never on previews, searches or empty pages, and always under the label "Advertisement".'))
            ->collapsible()
            ->columns(['default' => 1, 'md' => 2])
            ->schema([
                TextInput::make(Ads::PUBLISHER_ID)
                    ->label(__('AdSense publisher ID'))
                    ->helperText(__('From AdSense > Account > Account information, for example pub-1234567890123456. Leave empty to use the ID set on the server. It also fills /ads.txt.'))
                    ->regex('/^(ca-)?(pub-)?\d{10,20}$/i')
                    ->trim()
                    ->maxLength(30)
                    ->placeholder(config('site.adsense.publisher_id') ?: 'pub-')
                    ->autocomplete(false)
                    ->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make(Ads::PARAGRAPH)
                    ->label(__('Ad inside a story after paragraph'))
                    ->helperText(__('Only in stories that have at least one more paragraph after it.'))
                    ->integer()
                    ->minValue(1)
                    ->maxValue(20)
                    ->placeholder((string) Ads::DEFAULT_PARAGRAPH),
                ...array_map(self::slotFields(...), array_keys(Ads::SLOTS)),
            ]);
    }

    private static function slotFields(string $slot): Fieldset
    {
        $mode = Ads::key($slot, 'mode');
        $is = fn (string $wanted) => fn (Get $get): bool => $get($mode) === $wanted;

        return Fieldset::make(__(Ads::SLOTS[$slot]))
            ->columns(['default' => 1, 'md' => 2])
            ->columnSpanFull()
            ->schema([
                Select::make($mode)
                    ->label(__('Shows'))
                    ->options([
                        'off' => __('Nothing (off)'),
                        'adsense' => __('Google AdSense ad unit'),
                        'house' => __('Our own banner'),
                    ])
                    ->default('off')
                    ->selectablePlaceholder(false)
                    ->live()
                    ->columnSpanFull(),
                TextInput::make(Ads::key($slot, 'unit'))
                    ->label(__('AdSense ad unit ID'))
                    ->helperText(__('The data-ad-slot number of a display ad unit made in AdSense > Ads > By ad unit.'))
                    ->regex('/^\d{5,20}$/')
                    ->trim()
                    ->maxLength(20)
                    ->autocomplete(false)
                    ->extraInputAttributes(['dir' => 'ltr'])
                    ->visible($is('adsense'))
                    ->required($is('adsense')),
                FileUpload::make(Ads::key($slot, 'image'))
                    ->label(__('Banner picture'))
                    ->helperText(__('JPEG, PNG, WebP or GIF, up to 2 MB. A wide picture suits the slots in the page; the sidebar suits about 600 x 500.'))
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                    ->maxSize(2048)
                    ->disk('public')
                    ->directory('ads')
                    ->visibility('public')
                    ->columnSpanFull()
                    ->visible($is('house'))
                    ->required($is('house')),
                TextInput::make(Ads::key($slot, 'link'))
                    ->label(__('Banner link'))
                    ->url()
                    ->rule('starts_with:https://,http://')
                    ->trim()
                    ->maxLength(255)
                    ->placeholder('https://')
                    ->extraInputAttributes(['dir' => 'ltr'])
                    ->visible($is('house'))
                    ->required($is('house')),
                TextInput::make(Ads::key($slot, 'alt'))
                    ->label(__('Banner text for screen readers'))
                    ->trim()
                    ->maxLength(150)
                    ->extraInputAttributes(['dir' => 'auto'])
                    ->visible($is('house')),
            ]);
    }

    /** @return array<string, mixed> the form state for every advertising setting */
    public static function fill(SiteSettings $settings): array
    {
        $state = [
            Ads::PUBLISHER_ID => $settings->get(Ads::PUBLISHER_ID),
            Ads::PARAGRAPH => $settings->get(Ads::PARAGRAPH),
        ];

        foreach (array_keys(Ads::SLOTS) as $slot) {
            $state[Ads::key($slot, 'mode')] = $settings->get(Ads::key($slot, 'mode')) ?? 'off';
            foreach (['unit', 'image', 'link', 'alt'] as $field) {
                $state[Ads::key($slot, $field)] = $settings->get(Ads::key($slot, $field));
            }
        }

        return $state;
    }

    /**
     * Stores the validated form state. $put writes a key only once it holds something (or held something before).
     *
     * @param  array<string, mixed>  $data
     * @param  callable(string, ?string): void  $put
     */
    public static function save(array $data, callable $put): void
    {
        $text = fn (string $key): ?string => is_string($data[$key] ?? null) ? $data[$key] : (is_int($data[$key] ?? null) ? (string) $data[$key] : null);

        $put(Ads::PUBLISHER_ID, Ads::normalisePublisherId($text(Ads::PUBLISHER_ID)));
        $put(Ads::PARAGRAPH, $text(Ads::PARAGRAPH));

        foreach (array_keys(Ads::SLOTS) as $slot) {
            $mode = $text(Ads::key($slot, 'mode'));
            $put(Ads::key($slot, 'mode'), in_array($mode, ['adsense', 'house'], true) ? $mode : null);

            // A field hidden by the chosen mode is not in $data: what it held stays, so switching back restores it.
            foreach (['unit', 'link', 'alt'] as $field) {
                if (array_key_exists(Ads::key($slot, $field), $data)) {
                    $put(Ads::key($slot, $field), $text(Ads::key($slot, $field)));
                }
            }

            if (! array_key_exists(Ads::key($slot, 'image'), $data)) {
                continue;
            }

            // A FileUpload holds one path, possibly keyed by a temporary id.
            $image = $data[Ads::key($slot, 'image')];
            $image = is_array($image) ? (array_values($image)[0] ?? null) : $image;
            $image = is_string($image) && $image !== '' ? $image : null;
            $put(Ads::key($slot, 'image'), $image);
            $put(Ads::key($slot, 'size'), $image === null ? null : Ads::measure($image));
        }
    }
}
