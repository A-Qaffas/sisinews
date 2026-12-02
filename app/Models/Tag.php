<?php

namespace App\Models;

use App\Enums\Locale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tag extends Model
{
    public function translations(): HasMany
    {
        return $this->hasMany(TagTranslation::class);
    }

    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class);
    }

    public function nameIn(Locale $locale): string
    {
        $t = $this->translations->firstWhere('locale', $locale)
            ?? $this->translations->firstWhere('locale', $locale->other());

        return $t?->name ?? '';
    }

    /**
     * The tag's public page in $locale (/{locale}/tag/{slug}), by this language's slug or else the other's: the page
     * finds a tag by either, and lists the stories in the reader's language. Reads the loaded `translations`.
     */
    public function urlIn(Locale $locale): ?string
    {
        $t = $this->translations->firstWhere('locale', $locale)
            ?? $this->translations->firstWhere('locale', $locale->other());

        return filled($t?->slug) ? route('tag', ['locale' => $locale->value, 'slug' => $t->slug]) : null;
    }
}
