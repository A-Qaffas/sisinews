<?php

namespace App\Filament\Pages;

use App\Enums\Locale;
use App\Filament\Support\AdminNavigationGroup;
use App\Filament\Support\AdvertisingSettings;
use App\Filament\Support\InfoBarSettings;
use App\Filament\Support\TaxonomyLabels;
use App\Models\SiteSetting;
use App\Models\Tag;
use App\Services\SiteSettings;
use App\Services\TopEvent;
use App\Support\Masthead;
use App\Support\SocialProfiles;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\CanUseDatabaseTransactions;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * Site > Site settings: the masthead credits, the top info bar (InfoBarSettings), the home page's top-event banner,
 * the site's own social pages and advertising (AdvertisingSettings).
 * Active administrators only
 * (SiteSettingPolicy): everyone else gets no menu item and a 403, on the first load and on every Livewire call.
 *
 * @property-read Schema $form
 */
class ManageSiteSettings extends Page
{
    use CanUseDatabaseTransactions;
    use HasUnsavedDataChangesAlert;

    protected static ?string $slug = 'site-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::Cog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Site;

    protected static ?int $navigationSort = 2;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Gate::allows('manage', SiteSetting::class);
    }

    public function getTitle(): string|Htmlable
    {
        return __('Site settings');
    }

    // Filament reads the menu label from the static $title, which a translated string cannot be.
    public static function getNavigationLabel(): string
    {
        return __('Site settings');
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Masthead'))
                    ->description(__('Printed beside the logo and at the bottom of every page, as in a newspaper. Leave a name empty to hide that line. English pages show only the English names, so until they are filled in English pages show no credits.'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        self::nameInput('chairman', Locale::Ar, __('Chairman of the Board (Arabic)')),
                        self::nameInput('chairman', Locale::En, __('Chairman of the Board (English)')),
                        self::nameInput('editor', Locale::Ar, __('Managing Editor (Arabic)')),
                        self::nameInput('editor', Locale::En, __('Managing Editor (English)')),
                    ]),
                InfoBarSettings::section(app(SiteSettings::class)),
                Section::make(__('Top event'))
                    ->description(__('A banner under the Most Read list on the home page. It leads to every story with the chosen tag, newest first, and hides itself in a language with no published story under that tag.'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Toggle::make(TopEvent::ENABLED)
                            ->label(__('Show the top event banner'))
                            ->live()
                            ->columnSpanFull(),
                        Select::make(TopEvent::TAG)
                            ->label(__('Tag'))
                            ->helperText(__('The keyword the event\'s stories are tagged with, for example the World Cup.'))
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => TaxonomyLabels::tagOptions(
                                Tag::query()
                                    ->with('translations')
                                    ->whereHas('translations', fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
                                    ->limit(50)
                                    ->get(),
                            ))
                            ->getOptionLabelUsing(fn ($value): ?string => ($tag = Tag::query()->with('translations')->find($value)) ? TaxonomyLabels::tag($tag) : null)
                            ->rule('exists:tags,id')
                            ->required(fn (Get $get): bool => (bool) $get(TopEvent::ENABLED))
                            ->columnSpanFull(),
                        self::titleInput(Locale::Ar, __('Banner title (Arabic)')),
                        self::titleInput(Locale::En, __('Banner title (English)')),
                    ]),
                Section::make(__('Social pages'))
                    ->description(__('The site\'s own pages, shown as icons in the footer and the top bar. Leave an address empty to hide that icon. These are not the share buttons on stories.'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema(array_map(
                        fn (string $network, string $label): TextInput => TextInput::make(SocialProfiles::key($network))
                            ->label($label)
                            ->url()
                            ->rule('starts_with:https://,http://')
                            ->trim()
                            ->maxLength(255)
                            ->placeholder('https://')
                            ->autocomplete(false)
                            ->extraInputAttributes(['dir' => 'ltr']),
                        array_keys(SocialProfiles::NETWORKS),
                        SocialProfiles::NETWORKS,
                    )),
                AdvertisingSettings::section(),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('Save'))->submit('save')->keyBindings(['mod+s']),
                    ])->key('form-actions'),
                ]),
        ]);
    }

    public function save(): void
    {
        // Livewire already re-checks access on every call (CanAuthorizeAccess); this keeps save() safe on its own.
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();
        $settings = app(SiteSettings::class);

        // Only the known keys: a crafted payload with extra "data.*" entries cannot create other settings.
        $this->wrapInDatabaseTransaction(function () use ($data, $settings): void {
            foreach (Masthead::keys() as $key) {
                $value = $data[$key] ?? null;
                $settings->set($key, is_string($value) ? $value : null);
            }

            // The newer settings get a row only once they hold something, so an untouched one leaves no empty row.
            $put = function (string $key, ?string $value) use ($settings): void {
                $value = $value === null ? null : trim($value);
                if (($value !== null && $value !== '') || $settings->get($key) !== null) {
                    $settings->set($key, $value);
                }
            };

            foreach (self::textKeys() as $key) {
                $value = $data[$key] ?? null;
                $put($key, is_string($value) ? $value : null);
            }

            $put(TopEvent::ENABLED, ($data[TopEvent::ENABLED] ?? false) ? '1' : null);
            $tag = filter_var($data[TopEvent::TAG] ?? null, FILTER_VALIDATE_INT);
            $put(TopEvent::TAG, $tag === false ? null : (string) $tag);

            InfoBarSettings::save($data, $put, $settings);
            AdvertisingSettings::save($data, $put);
        });

        $this->fillForm();
        $this->rememberData();

        Notification::make()->success()->title(__('Site settings saved'))->send();
    }

    private function fillForm(): void
    {
        $settings = app(SiteSettings::class);

        $this->form->fill([
            ...collect([...Masthead::keys(), ...self::textKeys()])->mapWithKeys(fn (string $key): array => [$key => $settings->get($key)])->all(),
            TopEvent::ENABLED => $settings->get(TopEvent::ENABLED) === '1',
            TopEvent::TAG => $settings->get(TopEvent::TAG),
            ...InfoBarSettings::fill($settings),
            ...AdvertisingSettings::fill($settings),
        ]);
    }

    /** @return list<string> the plain-text settings besides the masthead: banner titles and social addresses */
    private static function textKeys(): array
    {
        return [...array_map(TopEvent::titleKey(...), Locale::cases()), ...SocialProfiles::keys()];
    }

    private static function titleInput(Locale $locale, string $label): TextInput
    {
        return TextInput::make(TopEvent::titleKey($locale))
            ->label($label)
            ->helperText(__('Leave empty to use the tag\'s name.'))
            ->rule('string')
            ->trim()
            ->maxLength(TopEvent::MAX_TITLE)
            ->autocomplete(false)
            ->extraInputAttributes(['dir' => $locale->dir(), 'lang' => $locale->value]);
    }

    /** @param  string  $label  translated, naming the role and the language */
    private static function nameInput(string $role, Locale $locale, string $label): TextInput
    {
        return TextInput::make(Masthead::key($role, $locale))
            ->label($label)
            ->rule('string')
            ->trim()
            ->maxLength(Masthead::MAX_LENGTH)
            ->autocomplete(false)
            ->extraInputAttributes(['dir' => $locale->dir(), 'lang' => $locale->value]);
    }
}
