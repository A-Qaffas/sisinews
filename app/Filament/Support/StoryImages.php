<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\TextInput;
use Filament\Support\Enums\Width;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Pictures in a story: the hero upload and the "add picture" button of the story editor share one set of rules.
 *
 * - Phones: a 12-48 MP photo is shrunk IN THE BROWSER before it is sent (the host has 128 MB of PHP memory and a slow
 *   upload is the usual phone failure), to at most LONG_SIDE px, never enlarged, at the browser's JPEG quality
 *   (0.92): enough for a full-width picture on a retina laptop, so nothing looks recompressed. The size limit is
 *   checked on what is sent, so a big original passes once it has been shrunk.
 * - iPhone HEIC: Safari on the phone itself converts to JPEG on upload because HEIC is not in the accepted list; a
 *   HEIC file picked on a computer is refused with the helper text below saying what to do.
 * - Crop "like Facebook": the pencil on the picture opens the editor with the ratios below (free first).
 * - The caption typed with a picture in the text is kept as its alt text, which the public page prints under the
 *   picture (App\Support\Html\ReaderCaptions) and which a future picture library can search.
 */
final class StoryImages
{
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** KB, checked after the in-browser shrink. */
    public const MAX_KB = 10240;

    public const LONG_SIDE = '2400';

    /** null = free crop. Labels are built by Filament ("16:9", "Free"). */
    public const RATIOS = [null, '16:9', '4:3', '1:1', '4:5'];

    /** The page shows the hero at 16:9, so that ratio comes first there; the other ratios are still offered. */
    public const HERO_RATIOS = ['16:9', '4:3', '1:1', null];

    public static function helperText(): string
    {
        return __('JPG, PNG or WebP. Large phone photos are shrunk before upload. iPhone photos (HEIC) upload fine from the phone itself; on a computer, save them as JPG first.');
    }

    /** The shared upload rules, for the hero field and the picture dialog. */
    public static function configure(FileUpload $upload, array $ratios = self::RATIOS): FileUpload
    {
        return $upload
            // image() first: it sets image/*, which acceptedFileTypes() then narrows (SVG can carry script).
            ->image()
            ->acceptedFileTypes(self::TYPES)
            ->maxSize(self::MAX_KB)
            ->automaticallyResizeImagesMode('contain')
            ->automaticallyResizeImagesToWidth(self::LONG_SIDE)
            ->automaticallyResizeImagesToHeight(self::LONG_SIDE)
            ->automaticallyUpscaleImagesWhenResizing(false)
            ->imageEditorAspectRatioOptions($ratios);
    }

    /**
     * Replaces the editor's own "attach files" dialog (same name, so the toolbar button and a click on a picture
     * open this one). The insert/update commands are Filament's, unchanged; what differs is the picture field
     * (shrink, crop, clear types) and a caption field that says what it is for.
     */
    public static function editorAction(): Action
    {
        return Action::make('attachFiles')
            ->label(__('Add picture'))
            ->modalHeading(fn (array $arguments): string => filled($arguments['src'] ?? null) ? __('Edit picture') : __('Add picture'))
            ->modalSubmitActionLabel(fn (array $arguments): string => filled($arguments['src'] ?? null) ? __('Save') : __('Insert'))
            ->modalWidth(Width::Large)
            // A locked version (or one with uploads switched off) must not accept pictures through a crafted call.
            ->hidden(fn (RichEditor $component): bool => $component->isDisabled() || ! $component->hasFileAttachments())
            ->fillForm(fn (array $arguments): array => ['alt' => $arguments['alt'] ?? null])
            ->schema(fn (array $arguments, RichEditor $component): array => [
                self::configure(FileUpload::make('file'))
                    ->label(filled($arguments['src'] ?? null) ? __('Replace the picture') : __('Picture'))
                    ->hiddenLabel(blank($arguments['src'] ?? null))
                    ->helperText(self::helperText())
                    ->imageEditor()
                    ->storeFiles(false)
                    ->required(blank($arguments['src'] ?? null)),
                TextInput::make('alt')
                    ->label(__('Caption'))
                    ->helperText(__('Shown under the picture in the story. Say what or who is in it, and where.'))
                    ->maxLength(300)
                    ->extraInputAttributes(['dir' => 'auto']),
            ])
            ->action(function (array $arguments, array $data, RichEditor $component, Component $livewire): void {
                $alt = filled($data['alt'] ?? null) ? trim((string) $data['alt']) : null;

                if ($data['file'] ?? null) {
                    $id = (string) Str::orderedUuid();

                    data_set($livewire, "componentFileAttachments.{$component->getStatePath()}.{$id}", $data['file']);
                    $src = $component->getUploadedFileAttachmentTemporaryUrl($data['file']);
                }

                if (filled($arguments['src'] ?? null)) {
                    // Filament's own fix: the selection can arrive as text, but the update needs the image node.
                    if (($arguments['editorSelection']['type'] ?? null) !== 'node') {
                        $arguments['editorSelection']['type'] = 'node';
                        $arguments['editorSelection']['anchor']--;

                        unset($arguments['editorSelection']['head']);
                    }

                    $component->runCommands(
                        [EditorCommand::make('updateAttributes', arguments: ['image', [
                            'alt' => $alt,
                            'id' => $id ?? $arguments['id'] ?? null,
                            'src' => $src ?? $arguments['src'],
                        ]])],
                        editorSelection: $arguments['editorSelection'],
                    );

                    return;
                }

                if (blank($id ?? null) || blank($src ?? null)) {
                    return;
                }

                $component->runCommands(
                    [EditorCommand::make('insertContent', arguments: [[
                        'type' => 'image',
                        'attrs' => ['alt' => $alt, 'id' => $id, 'src' => $src],
                    ]])],
                    editorSelection: $arguments['editorSelection'],
                );
            });
    }
}
