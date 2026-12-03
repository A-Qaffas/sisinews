<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Field;
use Illuminate\Validation\Rule;

/**
 * A grid of library thumbnails with a search box, like WordPress's "Media Library" tab: the journalist types part of
 * a caption or keyword, clicks a picture, and the field's state is that picture's id (App\Models\Media).
 *
 * The grid is filled in the browser from MediaSearchController (30 small WebP thumbnails per page, "Show more" for
 * the next page), so opening it never loads the full pictures or the whole library.
 */
class MediaPicker extends Field
{
    protected string $view = 'filament.forms.media-picker';

    protected function setUp(): void
    {
        parent::setUp();

        // Only a picture that is in the library and not hidden, whatever a crafted request sends.
        $this->rule(Rule::exists('media', 'id')->whereNull('hidden_at'));
    }

    public function getSearchUrl(): string
    {
        return route('filament.admin.picture-search');
    }
}
