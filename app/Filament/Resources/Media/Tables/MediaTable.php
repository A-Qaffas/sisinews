<?php

namespace App\Filament\Resources\Media\Tables;

use App\Enums\Permission;
use App\Filament\Support\StatusPresenter;
use App\Models\Media;
use App\Models\User;
use App\Support\Media\HeroImages;
use App\Support\Media\MediaLibrary;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Image;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The library as a grid of thumbnails (24 per page, the 480 px WebP, lazy-loaded), newest first. One search box
 * looks in both captions, the keywords and the file name.
 */
class MediaTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                Stack::make([
                    ImageColumn::make('thumb')
                        ->label(__('Picture'))
                        ->state(fn (Media $record): string => MediaLibrary::hasThumb($record->path) ? HeroImages::variantPath($record->path, 'thumb') : $record->path)
                        ->disk(MediaLibrary::DISK)
                        ->visibility('public')
                        ->checkFileExistence(false)
                        ->imageHeight('9rem')
                        ->extraImgAttributes(fn (Media $record): array => [
                            'loading' => 'lazy',
                            'alt' => (string) $record->caption(),
                            'style' => 'width: 100%; object-fit: cover; border-radius: 0.375rem;',
                        ]),
                    TextColumn::make('caption')
                        ->label(__('Caption'))
                        ->state(fn (Media $record): ?string => $record->caption())
                        ->placeholder(__('No caption yet'))
                        ->lineClamp(2)
                        ->extraAttributes(['dir' => 'auto'])
                        ->searchable(query: fn (Builder $query, string $search): Builder => $query->matching($search)),
                    TextColumn::make('details')
                        ->state(fn (Media $record): string => self::details($record))
                        ->color('gray')
                        ->size('xs'),
                    TextColumn::make('hidden_at')
                        ->state(fn (Media $record): ?string => $record->isHidden() ? __('Hidden from the library') : null)
                        ->badge()
                        ->color('danger'),
                ])->space(2),
            ])
            ->contentGrid(['default' => 2, 'md' => 3, 'lg' => 4, 'xl' => 6])
            ->searchPlaceholder(__('Search captions and keywords'))
            ->defaultSort('id', 'desc')
            ->paginated([24, 48, 96])
            ->defaultPaginationPageOption(24)
            ->recordUrl(null)
            ->emptyStateHeading(__('No pictures yet'))
            ->emptyStateDescription(__('Pictures join the library when a story with pictures is saved, or with "Upload pictures".'))
            ->filters([
                Filter::make('mine')
                    ->label(__('Uploaded by me'))
                    ->query(fn (Builder $query): Builder => $query->where('uploaded_by', auth()->id())),
                Filter::make('uncaptioned')
                    ->label(__('Without a caption'))
                    ->query(fn (Builder $query): Builder => $query->whereNull('alt_ar')->whereNull('alt_en')),
                TernaryFilter::make('hidden')
                    ->label(__('Hidden pictures'))
                    ->placeholder(__('All pictures'))
                    ->trueLabel(__('Only hidden pictures'))
                    ->falseLabel(__('Only pictures in the library'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('hidden_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('hidden_at'),
                        blank: fn (Builder $query): Builder => $query,
                    )
                    ->default(false)
                    ->visible(fn (): bool => self::canManage()),
            ])
            ->recordActions([
                self::editAction(),
                Action::make('hide')
                    ->label(__('Remove from library'))
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('Remove this picture from the library?'))
                    ->modalDescription(__('The picture is not deleted: every story that uses it keeps showing it. It only stops being offered in the library. You can show it again later.'))
                    ->modalSubmitActionLabel(__('Remove from library'))
                    ->authorize('delete')
                    ->visible(fn (Media $record): bool => ! $record->isHidden())
                    ->action(fn (Media $record) => $record->forceFill(['hidden_at' => now()])->save())
                    ->successNotificationTitle(__('Removed from the library')),
                Action::make('unhide')
                    ->label(__('Show in library again'))
                    ->icon(Heroicon::OutlinedEye)
                    ->authorize('restore')
                    ->visible(fn (Media $record): bool => $record->isHidden())
                    ->action(fn (Media $record) => $record->forceFill(['hidden_at' => null])->save())
                    ->successNotificationTitle(__('Back in the library')),
            ]);
    }

    private static function editAction(): Action
    {
        return Action::make('edit')
            ->label(__('Edit caption'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->authorize('update')
            ->modalHeading(__('Picture details'))
            ->modalSubmitActionLabel(__('Save'))
            ->fillForm(fn (Media $record): array => $record->only(['alt_ar', 'alt_en', 'keywords']))
            ->schema(fn (Media $record): array => [
                Image::make(self::previewUrl($record), (string) $record->caption())
                    ->imageHeight('14rem'),
                TextInput::make('alt_ar')
                    ->label(__('Arabic caption'))
                    ->helperText(__('Offered as the caption when the picture is put in a story. Say what or who is in it, and where.'))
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
            ->action(function (Media $record, array $data): void {
                $record->fill([
                    'alt_ar' => self::nullIfBlank($data['alt_ar'] ?? null),
                    'alt_en' => self::nullIfBlank($data['alt_en'] ?? null),
                    'keywords' => self::nullIfBlank($data['keywords'] ?? null),
                ])->save();
            })
            ->successNotificationTitle(__('Saved'));
    }

    private static function details(Media $record): string
    {
        $parts = [];
        if ($record->width && $record->height) {
            $parts[] = "{$record->width}×{$record->height}";
        }
        $parts[] = StatusPresenter::when($record->created_at, StatusPresenter::dateFormat(withYear: true));

        return implode(' · ', array_filter($parts));
    }

    private static function previewUrl(Media $record): string
    {
        return HeroImages::url($record->path, 'card') ?? $record->url();
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasPermission(Permission::ManageMedia);
    }

    private static function nullIfBlank(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
