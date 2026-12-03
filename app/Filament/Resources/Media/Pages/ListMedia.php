<?php

namespace App\Filament\Resources\Media\Pages;

use App\Enums\Locale;
use App\Filament\Resources\Media\MediaResource;
use App\Filament\Support\StoryImages;
use App\Models\Media;
use App\Support\Media\MediaLibrary;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;

class ListMedia extends ListRecords
{
    protected static string $resource = MediaResource::class;

    /** At most this many pictures per upload: each is checked and thumbnailed on a small shared server. */
    public const MAX_FILES = 10;

    public function getTitle(): string
    {
        return __('Picture library');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label(__('Upload pictures'))
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->authorize('create', Media::class)
                ->modalHeading(__('Upload pictures to the library'))
                ->modalSubmitActionLabel(__('Upload'))
                ->schema([
                    StoryImages::configure(FileUpload::make('files'))
                        ->label(__('Pictures'))
                        ->helperText(StoryImages::helperText().' '.__('Up to :count at a time.', ['count' => self::MAX_FILES]))
                        ->multiple()
                        ->maxFiles(self::MAX_FILES)
                        ->imageEditor()
                        ->disk(MediaLibrary::DISK)
                        ->directory(MediaLibrary::DIRECTORY)
                        ->visibility('public')
                        ->required(),
                    TextInput::make('alt_ar')
                        ->label(__('Arabic caption'))
                        ->helperText(__('Given to every picture of this upload; each can be changed afterwards.'))
                        ->maxLength(300)
                        ->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar']),
                    TextInput::make('alt_en')
                        ->label(__('English caption'))
                        ->maxLength(300)
                        ->extraInputAttributes(['dir' => 'ltr', 'lang' => 'en']),
                    TextInput::make('keywords')
                        ->label(__('Search words'))
                        ->helperText(__('Extra words to find the picture by (names, places, events), separated by commas. Readers never see them.'))
                        ->maxLength(500)
                        ->extraInputAttributes(['dir' => 'auto']),
                ])
                ->action(function (array $data): void {
                    foreach (Arr::wrap($data['files'] ?? []) as $path) {
                        MediaLibrary::register(
                            (string) $path,
                            [Locale::Ar->value => $data['alt_ar'] ?? null, Locale::En->value => $data['alt_en'] ?? null],
                            $data['keywords'] ?? null,
                            auth()->id(),
                        );
                    }
                })
                ->successNotificationTitle(__('Added to the library')),
        ];
    }
}
