<?php

namespace App\Filament\Resources\Articles\Schemas;

use App\Editorial\Transition;
use App\Enums\Locale;
use App\Enums\Permission;
use App\Enums\TranslationStatus;
use App\Filament\Resources\Articles\Support\ArticleAccess;
use App\Filament\Resources\Articles\Support\BreakingDuration;
use App\Filament\Support\MediaLibraryActions;
use App\Filament\Support\StatusPresenter;
use App\Filament\Support\StoryImages;
use App\Filament\Support\Taxonomy\TagKeywords;
use App\Filament\Support\VideoBlock;
use App\Models\Article;
use App\Models\User;
use App\Support\Slugger;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use League\Flysystem\UnableToCheckFileExistence;

/**
 * Status is never a form field: workflow state changes only through the header
 * actions on the edit page, which call EditorialWorkflow.
 */
class ArticleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                self::changesRequestedCallout(Locale::Ar),
                self::changesRequestedCallout(Locale::En),
                Grid::make(['default' => 1, 'xl' => 3])->schema([
                    Tabs::make(__('Languages'))
                        ->tabs([self::languageTab(Locale::Ar), self::languageTab(Locale::En)])
                        ->activeTab(fn (?Article $record): int => self::tabWaitingOnUser($record))
                        ->columnSpan(['xl' => 2]),
                    Group::make([self::detailsSection(), self::imageSection()])
                        ->columnSpan(['xl' => 1]),
                ]),
            ]);
    }

    /** The reviewer's most recent note, shown above the form to whoever must act on it. */
    private static function changesRequestedCallout(Locale $locale): Callout
    {
        $language = StatusPresenter::language($locale);

        return Callout::make(__('Changes requested on the :language version', ['language' => $language]))
            ->danger()
            ->description(function (?Article $record) use ($locale): ?HtmlString {
                $change = $record?->translation($locale)?->loadMissing('statusChanges.user')
                    ->statusChanges->firstWhere('transition', Transition::RequestChanges);
                if ($change === null) {
                    return null;
                }

                $by = e($change->user?->name ?? __('A reviewer'));
                $at = e(StatusPresenter::when($change->created_at, StatusPresenter::dateFormat(withYear: true)));
                $line = __(':name on :date:', ['name' => "<strong>{$by}</strong>", 'date' => $at]);

                // The note is free text in either language, whatever the page's language: dir=auto lets each note read its own way.
                return new HtmlString($line.'<div dir="auto">'.nl2br(e((string) $change->note)).'</div>');
            })
            ->visible(fn (?Article $record): bool => $record?->translation($locale)?->status === TranslationStatus::ChangesRequested);
    }

    private static function languageTab(Locale $locale): Tab
    {
        return Tab::make(StatusPresenter::language($locale))
            ->badge(fn (?Article $record): ?string => StatusPresenter::shortLabel($record?->translation($locale)))
            ->badgeColor(fn (?Article $record): string => StatusPresenter::stateColor($record?->translation($locale)))
            ->schema([
                View::make('filament.forms.translation-status')
                    ->viewData(fn (?Article $record): array => [
                        'translation' => $record?->translation($locale)?->loadMissing('statusChanges.user'),
                        'locale' => $locale,
                        'canEdit' => ArticleAccess::canEditTranslation(self::user(), $record, $locale),
                        'lostSection' => ArticleAccess::lostSectionName(self::user(), $record),
                    ])
                    ->visible(fn (?Article $record): bool => $record !== null),
                self::translationFields($locale),
            ]);
    }

    /**
     * Opens the story on the language that needs this person next: a reviewer's pending review,
     * an author's draft or sent-back text. Otherwise the first tab, as before.
     */
    private static function tabWaitingOnUser(?Article $record): int
    {
        if ($record === null) {
            return 1;
        }

        $user = self::user();

        foreach (Locale::cases() as $index => $locale) {
            $status = $record->translation($locale)?->status;
            $waiting = $user->hasPermission(Permission::PublishStories)
                ? $status === TranslationStatus::InReview
                : $status?->isAuthorEditable() === true && ArticleAccess::canEditTranslation($user, $record, $locale);

            if ($waiting) {
                return $index + 1;
            }
        }

        return 1;
    }

    private static function translationFields(Locale $locale): Group
    {
        $language = StatusPresenter::language($locale);
        $direction = ['dir' => $locale->dir(), 'lang' => $locale->value];

        return Group::make([
            TextInput::make('title')
                ->label(__('Headline'))
                ->maxLength(255)
                ->required(fn (Get $get, ?Article $record): bool => self::languageIsInUse($locale, $get, $record)
                    || ($locale === Locale::Ar && ! self::languageIsInUse(Locale::En, $get, $record, '../en.')))
                ->live(onBlur: true)
                ->afterStateUpdated(function (Get $get, Set $set, ?string $state, ?string $old): void {
                    $slug = trim((string) $get('slug'));
                    if ($slug === '' || $slug === Slugger::make((string) $old)) {
                        $set('slug', Slugger::make((string) $state));
                    }
                })
                ->extraInputAttributes($direction),
            TextInput::make('slug')
                ->label(__('URL slug'))
                ->helperText(__('Built from the headline when left blank. It only decorates the address; the story is found by its number.'))
                ->maxLength(255)
                ->extraInputAttributes($direction),
            Textarea::make('excerpt')
                ->label(__('Summary'))
                ->helperText(__('Shown on cards and in search results (:language).', ['language' => $language]))
                ->rows(3)
                ->maxLength(500)
                ->extraInputAttributes($direction),
            // "Insert video": a pasted YouTube/Facebook/Instagram/TikTok/X/Vimeo link becomes a video card (VideoBlock).
            VideoBlock::on(RichEditor::make('body'))
                ->label(__('Story'))
                ->toolbarButtons([
                    ['bold', 'italic', 'underline', 'link'],
                    ['h2', 'h3'],
                    ['blockquote', 'bulletList', 'orderedList', 'horizontalRule'],
                    ['attachFiles', MediaLibraryActions::EDITOR_TOOL, 'insertVideo', 'table'],
                    ['undo', 'redo'],
                ])
                ->linkProtocols(['http', 'https', 'mailto'])
                // Filament's upload endpoint for pictures in the text ignores the disabled state, so the same rule that
                // locks the field must switch uploads off; otherwise a locked version could still put files on the public disk.
                ->fileAttachments(fn (?Article $record): bool => ArticleAccess::canEditTranslation(self::user(), $record, $locale))
                ->getFileAttachmentUrlUsing(fn (mixed $file): ?string => self::attachmentUrl($file))
                ->fileAttachmentsDisk('public')
                ->fileAttachmentsDirectory('articles/inline')
                ->fileAttachmentsVisibility('public')
                ->fileAttachmentsAcceptedFileTypes(StoryImages::TYPES)
                ->fileAttachmentsMaxSize(StoryImages::MAX_KB)
                // Same button, our dialog: shrink and crop the picture, and a caption field that says it is printed.
                ->registerActions([StoryImages::editorAction()])
                // Picture library: reuse a picture already on the site (App\Filament\Support\MediaLibraryActions).
                ->tools([MediaLibraryActions::editorTool()])
                ->registerActions([MediaLibraryActions::editorAction()])
                ->minHeight('20rem')
                ->extraInputAttributes($direction),
            TextInput::make('hero_caption')
                ->label(__('Image caption'))
                ->maxLength(255)
                ->extraInputAttributes($direction),
            Textarea::make('meta_description')
                ->label(__('Search engine description'))
                ->rows(2)
                ->maxLength(300)
                ->extraInputAttributes($direction),
        ])
            ->statePath($locale->value)
            ->disabled(fn (?Article $record): bool => ! ArticleAccess::canEditTranslation(self::user(), $record, $locale));
    }

    /**
     * A language is "in use" once it has a stored version or any field is filled; only then
     * does it need a headline. A story may exist in one language only.
     *
     * @param  string  $prefix  path to the language group relative to the calling field
     */
    private static function languageIsInUse(Locale $locale, Get $get, ?Article $record, string $prefix = ''): bool
    {
        if ($record?->translation($locale) !== null) {
            return true;
        }

        foreach (['title', 'slug', 'excerpt', 'hero_caption', 'meta_description'] as $field) {
            if (filled(trim((string) $get($prefix.$field)))) {
                return true;
            }
        }

        $body = $get($prefix.'body');

        return is_string($body) && trim(strip_tags($body)) !== '';
    }

    private static function detailsSection(): Section
    {
        return Section::make(__('Story details'))->schema([
            Select::make('category_id')
                ->label(__('Category'))
                // A journalist is offered only the sections an admin assigned; Filament also rejects any other id on save.
                ->options(fn (?Article $record): array => ArticleAccess::categoryOptions(self::user(), $record))
                // A journalist with exactly one section has nothing to choose: start the new story there.
                ->default(function (): ?int {
                    $options = ArticleAccess::categoryOptions(self::user(), null);

                    return count($options) === 1 ? (int) array_key_first($options) : null;
                })
                ->required()
                ->searchable(),
            // One box: type, pick from the type-ahead or a chip below, Enter. New words become tags on save (TagKeywords).
            TagsInput::make('tag_names')
                ->label(__('Keywords'))
                ->placeholder(__('Type a keyword and press Enter'))
                ->suggestions(fn (): array => TagKeywords::allNames())
                ->splitKeys(['Enter', ',', '،'])
                ->nestedRecursiveRules(['string', 'max:'.TagKeywords::MAX_NAME])
                ->rules(['array', 'max:'.TagKeywords::MAX_PER_STORY])
                ->validationMessages(['max' => __('At most :max keywords per story.', ['max' => TagKeywords::MAX_PER_STORY])]),
            View::make('filament.forms.keyword-suggestions')
                ->viewData(fn (): array => ['names' => TagKeywords::allNames(), 'statePath' => 'data.tag_names'])
                ->hidden(fn (?Article $record): bool => ! ArticleAccess::canEditShell(self::user(), $record)),
            Select::make('author_id')
                ->label(__('Author'))
                ->options(fn (?Article $record): array => self::authorOptions($record))
                ->default(fn (): int => self::user()->getKey())
                ->required()
                ->searchable()
                ->visible(fn (): bool => self::user()->hasPermission(Permission::EditAllStories))
                ->disabled(fn (?Article $record): bool => ! ArticleAccess::canEditShell(self::user(), $record)),
            Toggle::make('is_featured')
                ->label(__('Featured on the front page')),
            Toggle::make('is_breaking')
                ->label(__('Breaking news'))
                ->helperText(__('Shows the headline in the red bar at the bottom of every page, then it goes by itself.'))
                ->live(),
            // How long the bar shows; ArticleWriter turns the choice into breaking_until (owner, 2026-12-02).
            Select::make('breaking_for')
                ->label(__('Show in the breaking bar for'))
                ->options(fn (?Article $record): array => self::breakingDurations($record))
                ->default(fn (?Article $record): string => $record?->isBreakingNow() ? BreakingDuration::KEEP : (string) BreakingDuration::DEFAULT_MINUTES)
                ->afterStateHydrated(fn (Select $component, ?Article $record) => $component->state(
                    $record?->isBreakingNow() ? BreakingDuration::KEEP : (string) BreakingDuration::DEFAULT_MINUTES,
                ))
                ->selectablePlaceholder(false)
                ->required(fn (Get $get): bool => (bool) $get('is_breaking'))
                ->live()
                ->visible(fn (Get $get): bool => (bool) $get('is_breaking')),
            DateTimePicker::make('breaking_until')
                ->label(__('Breaking until'))
                ->helperText(__('Cairo time.'))
                ->timezone(StatusPresenter::TIMEZONE)
                ->seconds(false)
                ->required()
                ->after('now')
                ->visible(fn (Get $get): bool => (bool) $get('is_breaking') && $get('breaking_for') === BreakingDuration::CUSTOM),
        ])->disabled(fn (?Article $record): bool => ! ArticleAccess::canEditShell(self::user(), $record));
    }

    /** @return array<string, string> the durations an editor picks from; "keep" only while the story is already in the bar */
    private static function breakingDurations(?Article $record): array
    {
        $options = [];

        if ($record?->isBreakingNow()) {
            $options[BreakingDuration::KEEP] = __('Keep the current end (:time)', [
                'time' => $record->breaking_until->copy()->timezone(StatusPresenter::TIMEZONE)->locale(app()->getLocale())->translatedFormat('j M, H:i'),
            ]);
        }

        foreach (BreakingDuration::MINUTES as $minutes) {
            $options[(string) $minutes] = BreakingDuration::label($minutes);
        }

        return $options + [BreakingDuration::CUSTOM => __('Until a time I choose')];
    }

    private static function imageSection(): Section
    {
        $canEdit = fn (?Article $record): bool => ArticleAccess::canEditShell(self::user(), $record);

        return Section::make(__('Hero image'))->schema([
            self::heroUpload('hero_image', $canEdit)
                ->label(__('Image'))
                // "Choose from the library" beside the label (App\Filament\Support\MediaLibraryActions).
                ->hintAction(MediaLibraryActions::heroAction($canEdit))
                ->helperText(StoryImages::helperText().' '.__('The pencil crops it; the story page shows it at 16:9.')),
            // Optional: the English edition's own picture (Article::hero_image_en). Empty = English shows the one above.
            // Same upload rules and the same lock as the hero; the automatic translation never touches it.
            self::heroUpload('hero_image_en', $canEdit)
                ->label(__('Different picture for the English version'))
                ->hintAction(MediaLibraryActions::englishHeroAction($canEdit))
                ->helperText(__('Optional. Leave it empty and the English site shows the picture above; the Arabic site always shows the picture above. Remove it to go back to the shared picture.'))
                ->live(),
            TextInput::make('hero_caption_en')
                ->label(__('Caption of the English picture'))
                ->helperText(__('In English. Printed under the English picture.'))
                ->maxLength(255)
                ->extraInputAttributes(['dir' => 'ltr', 'lang' => Locale::En->value])
                ->visible(fn (Get $get): bool => filled($get('hero_image_en'))),
        ])->disabled(fn (?Article $record): bool => ! $canEdit($record));
    }

    /**
     * The hero upload rules (StoryImages: crop presets, 2400 px shrink, 10 MB, HEIC), stored in articles/ on the public
     * disk; HeroImages makes the variants on save (ArticleWriter / ArticleObserver).
     *
     * @param  Closure(?Article): bool  $canEdit
     */
    private static function heroUpload(string $name, Closure $canEdit): FileUpload
    {
        return StoryImages::configure(FileUpload::make($name), StoryImages::HERO_RATIOS)
            ->disk('public')
            ->directory('articles')
            ->visibility('public')
            // A locked story shows its picture without the remove and pencil buttons, which would look usable.
            ->imageEditor($canEdit)
            ->deletable($canEdit)
            // A picture chosen from the library is a path this story did not upload: allowed when it is in the library.
            ->preventFilePathTampering(allowFilePathUsing: fn (string $file): bool => MediaLibraryActions::isLibraryPicture($file));
    }

    /**
     * Active staff, plus the story's current author even when that account is inactive (the launch stories are
     * credited to the inactive desk account): Filament refuses a value that is not among the options, so leaving the
     * byline out would make every save of such a story fail. ArticleWriter still refuses to MOVE a story to an
     * inactive account; keeping the same author is not a move.
     *
     * @return array<int, string> user id => name
     */
    public static function authorOptions(?Article $record): array
    {
        return User::query()
            ->where(fn ($query) => $query
                ->where('is_active', true)
                ->when($record?->author_id, fn ($query, int $authorId) => $query->orWhere('id', $authorId)))
            ->orderBy('name')
            ->get(['id', 'name', 'is_active'])
            ->mapWithKeys(fn (User $user): array => [$user->getKey() => $user->is_active ? $user->name : __(':name (inactive)', ['name' => $user->name])])
            ->all();
    }

    /**
     * Filament's own address lookup for a picture in the text (public disk, so no temporary URL), plus a guard: with
     * uploads switched off the upload endpoint stores nothing and then asks for the address of nothing, which
     * Filament would turn into a type error (a 500) instead of a quiet "no".
     */
    private static function attachmentUrl(mixed $file): ?string
    {
        if (! is_string($file) || $file === '') {
            return null;
        }

        $disk = Storage::disk('public');

        try {
            return $disk->exists($file) ? $disk->url($file) : null;
        } catch (UnableToCheckFileExistence) {
            return null;
        }
    }

    private static function user(): User
    {
        return auth()->user();
    }
}
