<?php

namespace App\Filament\Support;

use App\Enums\Locale;
use App\Models\Media;
use App\Models\User;
use App\Support\Media\MediaLibrary;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * "Choose from the library" wherever a story picture is picked: beside the hero image upload, and as a toolbar button
 * of the story editor next to "Add picture". Both open the same thumbnail grid (MediaPicker). Nothing is copied:
 * the story points at the library picture's existing file (hero: its path; text: its public URL).
 */
final class MediaLibraryActions
{
    public const EDITOR_TOOL = 'pictureLibrary';

    /** True for a picture the hero field may point at although it was not uploaded with this story. */
    public static function isLibraryPicture(string $path): bool
    {
        return MediaLibrary::isLibraryPath($path) && Media::query()->shown()->where('path', $path)->exists();
    }

    public static function canBrowse(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('viewAny', Media::class);
    }

    /**
     * Header action of the hero image section. Fills a blank hero caption with the library caption, never an existing one.
     *
     * @param  Closure(?Model): bool  $canEdit  the same rule that locks the hero field, given the story (null while new)
     */
    public static function heroAction(Closure $canEdit): Action
    {
        return self::pickerAction('chooseHeroFromLibrary', $canEdit)
            ->action(function (array $data, Get $get, Set $set, ?Model $record) use ($canEdit): void {
                if (! self::canBrowse() || ! $canEdit($record)) {
                    return;
                }

                $media = Media::query()->shown()->findOrFail($data['media_id']);

                $set('hero_image', [(string) Str::uuid() => $media->path]);

                // Only into a language the story is written in (any filled field makes a version required), and into
                // Arabic while no headline is typed yet: the story's default language.
                $noHeadline = blank($get('ar.title')) && blank($get('en.title'));
                foreach (Locale::cases() as $locale) {
                    $caption = $locale === Locale::Ar ? $media->alt_ar : $media->alt_en;
                    $inUse = filled($get("{$locale->value}.title")) || ($noHeadline && $locale === Locale::Ar);
                    if ($inUse && filled($caption) && blank($get("{$locale->value}.hero_caption"))) {
                        $set("{$locale->value}.hero_caption", $caption);
                    }
                }
            });
    }

    /**
     * The same picker for the English edition's own hero (Article::hero_image_en). Fills a blank English-picture
     * caption with the library's English caption, never an existing one.
     *
     * @param  Closure(?Model): bool  $canEdit  the same rule that locks the hero field
     */
    public static function englishHeroAction(Closure $canEdit): Action
    {
        return self::pickerAction('chooseEnglishHeroFromLibrary', $canEdit)
            ->action(function (array $data, Get $get, Set $set, ?Model $record) use ($canEdit): void {
                if (! self::canBrowse() || ! $canEdit($record)) {
                    return;
                }

                $media = Media::query()->shown()->findOrFail($data['media_id']);

                $set('hero_image_en', [(string) Str::uuid() => $media->path]);

                if (filled($media->alt_en) && blank($get('hero_caption_en'))) {
                    $set('hero_caption_en', $media->alt_en);
                }
            });
    }

    /** @param  Closure(?Model): bool  $canEdit */
    private static function pickerAction(string $name, Closure $canEdit): Action
    {
        return Action::make($name)
            ->label(__('Choose from the library'))
            ->icon(Heroicon::OutlinedSquares2x2)
            ->link()
            ->modalHeading(__('Picture library'))
            ->modalDescription(__('Search by caption or keyword, click a picture, then press "Use this picture".'))
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitActionLabel(__('Use this picture'))
            ->visible(fn (?Model $record): bool => self::canBrowse() && $canEdit($record))
            ->schema([
                MediaPicker::make('media_id')
                    ->hiddenLabel()
                    ->required()
                    ->validationMessages(['required' => __('Click a picture first.')]),
            ]);
    }

    /** The toolbar button; the editor lists self::EDITOR_TOOL among its toolbarButtons. */
    public static function editorTool(): RichEditorTool
    {
        return RichEditorTool::make(self::EDITOR_TOOL)
            ->label(__('Picture from the library'))
            ->icon(Heroicon::OutlinedSquares2x2)
            ->action();
    }

    /** What the toolbar button opens: pick, check the caption, insert at the cursor. */
    public static function editorAction(): Action
    {
        return Action::make(self::EDITOR_TOOL)
            ->label(__('Picture from the library'))
            ->modalHeading(__('Picture library'))
            ->modalDescription(__('Search by caption or keyword, click a picture, then press "Insert".'))
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitActionLabel(__('Insert'))
            // Same rule as "Add picture": a locked version cannot take pictures through a crafted call.
            ->hidden(fn (RichEditor $component): bool => $component->isDisabled() || ! self::canBrowse())
            ->schema(fn (RichEditor $component): array => [
                MediaPicker::make('media_id')
                    ->hiddenLabel()
                    ->required()
                    ->validationMessages(['required' => __('Click a picture first.')])
                    ->live()
                    ->afterStateUpdated(function (mixed $state, Set $set) use ($component): void {
                        $media = filled($state) ? Media::query()->shown()->find($state) : null;
                        if ($media !== null) {
                            $set('alt', $media->caption(self::editorLocale($component)));
                        }
                    }),
                TextInput::make('alt')
                    ->label(__('Caption'))
                    ->helperText(__('Shown under the picture in the story. Say what or who is in it, and where.'))
                    ->maxLength(300)
                    ->extraInputAttributes(['dir' => 'auto']),
            ])
            ->action(function (array $arguments, array $data, RichEditor $component): void {
                if ($component->isDisabled() || ! self::canBrowse()) {
                    return;
                }

                $media = Media::query()->shown()->findOrFail($data['media_id']);
                $alt = filled($data['alt'] ?? null) ? trim((string) $data['alt']) : null;

                $component->runCommands(
                    [EditorCommand::make('insertContent', arguments: [[
                        'type' => 'image',
                        'attrs' => ['alt' => $alt, 'src' => $media->url()],
                    ]])],
                    editorSelection: $arguments['editorSelection'] ?? null,
                );
            });
    }

    /** The language of the editor the button belongs to (its state path is data.ar.body or data.en.body). */
    private static function editorLocale(RichEditor $component): Locale
    {
        return str_contains('.'.$component->getStatePath().'.', '.en.') ? Locale::En : Locale::Ar;
    }
}
