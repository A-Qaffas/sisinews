<?php

namespace App\Filament\Resources\Media;

use App\Enums\Permission;
use App\Filament\Resources\Media\Pages\ListMedia;
use App\Filament\Resources\Media\Tables\MediaTable;
use App\Filament\Support\AdminNavigationGroup;
use App\Models\Media;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The picture library page (Newsroom > Picture library): a WordPress-like grid of every picture already on the
 * site, searchable by caption and keyword, where pictures can be uploaded, captioned and hidden. The same pictures
 * are offered by "Choose from the library" in the story form (App\Filament\Support\MediaLibraryActions).
 */
class MediaResource extends Resource
{
    protected static ?string $model = Media::class;

    protected static ?string $slug = 'pictures';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|\UnitEnum|null $navigationGroup = AdminNavigationGroup::Newsroom;

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return __('Picture library');
    }

    public static function getModelLabel(): string
    {
        return __('picture');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pictures');
    }

    public static function table(Table $table): Table
    {
        return MediaTable::configure($table);
    }

    /** Hidden pictures exist only for those who may show them again. */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery();

        return $user instanceof User && $user->hasPermission(Permission::ManageMedia) ? $query : $query->whereNull('hidden_at');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMedia::route('/'),
        ];
    }
}
