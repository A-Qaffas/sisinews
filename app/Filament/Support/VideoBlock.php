<?php

namespace App\Filament\Support;

use App\Enums\VideoProvider;
use App\Support\Video\ShortLinks;
use App\Support\Video\VideoBlocks;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\TextInput;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * "Insert video" in the story editor: the journalist pastes a link, the editor shows the video as a card with its
 * picture (YouTube) or its service's name, and the story page shows a click-to-play player in that place.
 *
 * Filament's own custom-block machinery does the inserting, moving, editing (pencil on the card) and deleting; this
 * class only says what the dialog asks and what the card looks like. What is stored is VideoBlocks::placeholder()
 * with the canonical link, so the dialog always reopens with a link that works.
 */
final class VideoBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return VideoBlocks::BLOCK_ID;
    }

    public static function getLabel(): string
    {
        return __('Video');
    }

    public static function getIcon(): Heroicon
    {
        return Heroicon::OutlinedFilm;
    }

    /** The toolbar button: opens the dialog of this block directly, without Filament's "blocks" side panel. */
    public static function toolbarButton(): RichEditorTool
    {
        return RichEditorTool::make('insertVideo')
            ->label(__('Insert video'))
            ->icon(Heroicon::OutlinedFilm)
            ->action('customBlock', "{ id: '".VideoBlocks::BLOCK_ID."', mode: 'insert' }");
    }

    public static function getPreviewLabel(array $config): string
    {
        $video = VideoBlocks::fromConfig($config);

        return $video === null ? __('Video') : __('Video: :provider', ['provider' => $video[0]->label()]);
    }

    public static function toPreviewHtml(array $config): ?string
    {
        $video = VideoBlocks::fromConfig($config);
        if ($video === null) {
            return '<p style="margin:0;color:#b91c1c">'.e(__('This video link is not recognised and will not be shown.')).'</p>';
        }

        [$provider, $ref] = $video;
        $url = e($provider->watchUrl($ref));
        $poster = $provider->posterUrl($ref);
        $note = $provider === VideoProvider::X
            ? __('Shown in the story as a link card: X has no player that can be embedded without its tracking script.')
            : __('Readers see a play button here; the :provider player loads only when they press it.', ['provider' => $provider->label()]);

        $picture = $poster !== null
            ? '<img src="'.e($poster).'" alt="" style="width:8rem;aspect-ratio:16/9;object-fit:cover;border-radius:.375rem;flex:none" loading="lazy">'
            : '<span style="display:grid;place-items:center;width:8rem;aspect-ratio:16/9;border-radius:.375rem;background:#162938;color:#fff;font-weight:700;flex:none">'.e($provider->label()).'</span>';

        return '<div style="display:flex;gap:.75rem;align-items:center">'.$picture
            .'<div style="min-width:0"><a href="'.$url.'" target="_blank" rel="noopener noreferrer" dir="ltr" style="word-break:break-all">'.$url.'</a>'
            .'<p style="margin:.25rem 0 0;font-size:.8125rem;opacity:.75">'.e($note).'</p></div></div>';
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('Insert video'))
            ->modalWidth(Width::Large)
            ->schema([
                TextInput::make('url')
                    ->label(__('Video link'))
                    ->placeholder('https://www.youtube.com/watch?v=…')
                    ->helperText(__('Copy the address of the video from the browser or from the app\'s Share > Copy link: YouTube, Facebook (video or reel), Instagram (post or reel), TikTok, X or Vimeo.'))
                    ->required()
                    ->maxLength(2048)
                    ->extraInputAttributes(['dir' => 'ltr'])
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (! is_string($value) || ShortLinks::resolve($value) === null) {
                            $fail(self::refusal(is_string($value) ? $value : ''));
                        }
                    }),
            ])
            // Stored as the canonical link (short links followed, tracking parameters dropped).
            ->mutateDataUsing(function (array $data): array {
                $video = ShortLinks::resolve((string) ($data['url'] ?? ''));

                return ['url' => $video === null ? '' : $video[0]->watchUrl($video[1])];
            });
    }

    /** Why a link was refused, in words a journalist can act on. */
    public static function refusal(string $input): string
    {
        if (VideoProvider::isShortLink($input)) {
            return __('This short link did not lead to a video. Open it in the browser, then copy the full address from the address bar and paste that.');
        }

        return __('This is not a video link we can show. Paste the link of one video from YouTube, Facebook, Instagram, TikTok, X or Vimeo (for example https://www.youtube.com/watch?v=…).');
    }

    /** Registers the block and its toolbar button on a story editor. */
    public static function on(RichEditor $editor): RichEditor
    {
        return $editor
            ->customBlocks([self::class])
            ->tools([self::toolbarButton()]);
    }
}
