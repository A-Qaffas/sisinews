<?php

namespace App\Models;

use App\Enums\Locale;
use App\Support\Media\MediaLibrary;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One picture in the library: a file on the public disk (`path`) plus what makes it findable again (caption in
 * each language, keywords). Rows are added by App\Support\Media\MediaLibrary whenever a story is saved with a
 * picture, by the library's own upload button, and once for the back catalogue by `sisi:media-backfill`.
 *
 * Hiding (`hidden_at`) is the only way to take a picture out of the library: the file is never deleted from here,
 * because stories may still show it (hero image by path, story text by URL).
 */
#[Fillable(['path', 'alt_ar', 'alt_en', 'keywords', 'width', 'height', 'size', 'uploaded_by'])]
class Media extends Model
{
    use HasFactory;

    protected $table = 'media';

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'size' => 'integer',
            'hidden_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @param  Builder<Media>  $query */
    public function scopeShown(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    /**
     * Caption, keyword or file name contains $search (both languages at once: a journalist types what they remember).
     *
     * @param  Builder<Media>  $query
     */
    public function scopeMatching(Builder $query, ?string $search): void
    {
        $search = trim((string) $search);
        if ($search === '') {
            return;
        }

        foreach (preg_split('/\s+/u', $search) ?: [] as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn (Builder $q) => $q
                ->where('alt_ar', 'like', $like)
                ->orWhere('alt_en', 'like', $like)
                ->orWhere('keywords', 'like', $like)
                ->orWhere('path', 'like', $like));
        }
    }

    /** The caption in $locale, else the other language's. */
    public function caption(?Locale $locale = null): ?string
    {
        $locale ??= Locale::current();
        $mine = $locale === Locale::Ar ? $this->alt_ar : $this->alt_en;
        $other = $locale === Locale::Ar ? $this->alt_en : $this->alt_ar;

        return filled($mine) ? $mine : (filled($other) ? $other : null);
    }

    public function url(): string
    {
        return MediaLibrary::url($this->path);
    }

    public function thumbUrl(): string
    {
        return MediaLibrary::thumbUrl($this->path);
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }
}
