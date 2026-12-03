<?php

namespace App\Models;

use App\Enums\Locale;
use App\Observers\ArticleObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Language-neutral shell of a story: who wrote it, its section, hero image and
 * breaking/featured flags. The words live in ArticleTranslation.
 *
 * `hero_image_en` / `hero_caption_en`: an optional different hero picture (and its caption) for the English edition
 * only. Blank = English shows `hero_image` like Arabic. Readers' pages never read either hero column directly: they
 * go through heroImageFor() / ArticleTranslation::heroImage() and heroCaption().
 */
#[Fillable(['category_id', 'author_id', 'hero_image', 'hero_image_en', 'hero_caption_en', 'is_featured', 'is_breaking', 'breaking_until'])]
#[ObservedBy(ArticleObserver::class)]
class Article extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'is_breaking' => 'boolean',
            'breaking_until' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(ArticleTranslation::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /** True when the English edition shows its own picture instead of the shared hero. */
    public function hasEnglishHero(): bool
    {
        return filled($this->hero_image_en);
    }

    /** The stored hero path readers of $locale see: the English override when set (English only), else the shared hero. */
    public function heroImageFor(Locale $locale): ?string
    {
        return $locale === Locale::En && $this->hasEnglishHero() ? $this->hero_image_en : $this->hero_image;
    }

    /** Reads the loaded relation (eager-load `translations` to avoid N+1). */
    public function translation(Locale $locale): ?ArticleTranslation
    {
        return $this->translations->firstWhere('locale', $locale);
    }

    /**
     * Breaking now = flagged and its end time still ahead. The flag always runs out: the panel makes the editor pick a
     * duration (owner, 2026-12-02), so a flag without an end time (set before that rule) shows nothing.
     */
    public function isBreakingNow(): bool
    {
        return $this->is_breaking && $this->breaking_until?->isFuture() === true;
    }
}
