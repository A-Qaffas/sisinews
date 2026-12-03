<?php

namespace App\Filament\Resources\Articles\Support;

use App\Enums\Locale;
use App\Enums\Permission;
use App\Filament\Support\Taxonomy\TagKeywords;
use App\Models\Article;
use App\Models\Category;
use App\Models\Tag;
use App\Models\User;
use App\Support\HtmlSanitizer;
use App\Support\Media\HeroImages;
use App\Support\Media\MediaLibrary;
use App\Support\Slugger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Persists the article form. Every write is re-checked against the policies here
 * (not only by disabling fields in the form), so a crafted payload cannot edit a
 * language or the shared shell the user has no right to touch. It never writes
 * `status` or `published_at`: only EditorialWorkflow does.
 */
final class ArticleWriter
{
    private const SHELL = ['category_id', 'hero_image', 'hero_image_en', 'hero_caption_en', 'is_featured', 'is_breaking', 'breaking_until'];

    /** @param  array<string, mixed>  $data */
    public function create(array $data, User $by): Article
    {
        $versions = $this->versionsToWrite($data);

        if ($versions === []) {
            throw ValidationException::withMessages(['data.ar.title' => __('Write a title in at least one language.')]);
        }

        $sectionId = $this->checkedSection($data, $by, null);

        return DB::transaction(function () use ($data, $by, $versions, $sectionId): Article {
            $article = new Article([...$this->shellAttributes($data, null), 'category_id' => $sectionId]);
            $article->author_id = $this->chosenAuthorId($data, $by) ?? $by->getKey();
            $article->save();

            $this->syncTags($article, $data);

            foreach ($versions as $locale => $fields) {
                $article->translations()->create([...$fields, 'locale' => $locale]);
            }

            $this->processHeroImage($article);

            return $article->load('translations');
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Article $article, array $data, User $by): Article
    {
        return DB::transaction(function () use ($article, $data, $by): Article {
            $article->load('translations');

            if (ArticleAccess::canEditShell($by, $article)) {
                $sectionId = $this->checkedSection($data, $by, $article);
                $article->fill([...$this->shellAttributes($data, $article), ...($sectionId === null ? [] : ['category_id' => $sectionId])]);
                if (($authorId = $this->chosenAuthorId($data, $by)) !== null) {
                    $article->author_id = $authorId;
                }
                $article->save();
                $this->syncTags($article, $data);
            }

            foreach ($this->versionsToWrite($data) as $locale => $fields) {
                $locale = Locale::from($locale);
                if (! ArticleAccess::canEditTranslation($by, $article, $locale)) {
                    continue;
                }

                $existing = $article->translation($locale);
                $existing === null
                    ? $article->translations()->create([...$fields, 'locale' => $locale])
                    : $existing->fill($fields)->save();
            }

            $this->processHeroImage($article);

            return $article->load('translations');
        });
    }

    /**
     * The section a story is written into must exist and be one $by may write in (a journalist: only the
     * sections an admin assigned). The form's select already offers nothing else; this is the check a
     * tampered request meets. An update that leaves the section alone is not checked again: whoever may
     * edit the story already holds its current section (ArticlePolicy::update).
     *
     * @param  array<string, mixed>  $data
     * @return ?int the section to store, or null when an update does not touch it
     */
    private function checkedSection(array $data, User $by, ?Article $current): ?int
    {
        if ($current !== null && ! array_key_exists('category_id', $data)) {
            return null;
        }

        $id = filter_var($data['category_id'] ?? null, FILTER_VALIDATE_INT);

        if ($current !== null && $id === (int) $current->category_id) {
            return $id;
        }
        if ($id === false || ! Category::query()->whereKey($id)->exists()) {
            throw ValidationException::withMessages(['data.category_id' => __('Choose a section from the list.')]);
        }
        if (! $by->canWriteIn($id)) {
            throw ValidationException::withMessages(['data.category_id' => __('You cannot write in that section. An admin chooses the sections each journalist may use.')]);
        }

        return $id;
    }

    /**
     * A breaking flag always gets an end time (BreakingDuration); clearing the flag clears it.
     *
     * @param  array<string, mixed>  $data
     */
    private function shellAttributes(array $data, ?Article $current): array
    {
        $shell = Arr::only($data, self::SHELL);

        // The English edition's own picture: its caption goes with it, so clearing the picture (English back on the
        // shared hero) leaves no caption behind to resurface under the next picture chosen.
        if (array_key_exists('hero_caption_en', $shell)) {
            $shell['hero_caption_en'] = $this->nullIfBlank($shell['hero_caption_en']);
        }
        if (array_key_exists('hero_image_en', $shell) && blank($shell['hero_image_en'])) {
            $shell['hero_image_en'] = null;
            $shell['hero_caption_en'] = null;
        }

        if (! array_key_exists('is_breaking', $shell)) {
            unset($shell['breaking_until']);
        } elseif (! $shell['is_breaking']) {
            $shell['breaking_until'] = null;
        } else {
            $choice = $data['breaking_for'] ?? null;
            $shell['breaking_until'] = BreakingDuration::resolve(is_scalar($choice) ? (string) $choice : null, $shell['breaking_until'] ?? null, $current);
        }

        return $shell;
    }

    /**
     * Only reviewers may hand a story to someone else; the target must be active staff.
     *
     * @param  array<string, mixed>  $data
     */
    private function chosenAuthorId(array $data, User $by): ?int
    {
        if (! $by->hasPermission(Permission::EditAllStories) || blank($data['author_id'] ?? null)) {
            return null;
        }

        return User::query()->whereKey($data['author_id'])->where('is_active', true)->value('id');
    }

    /**
     * The form sends keyword names (`tag_names`, created when new); `tags` (ids) is kept for other callers.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncTags(Article $article, array $data): void
    {
        if (array_key_exists('tag_names', $data)) {
            $article->tags()->sync(TagKeywords::resolve(Arr::wrap($data['tag_names'])));
        } elseif (array_key_exists('tags', $data)) {
            $article->tags()->sync(Tag::query()->whereKey(Arr::wrap($data['tags']))->pluck('id')->all());
        }
    }

    /**
     * A language is written only when its title is filled, so a story may exist in one language.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array<string, mixed>> locale value => cleaned columns
     */
    private function versionsToWrite(array $data): array
    {
        $versions = [];
        foreach (Locale::cases() as $locale) {
            $fields = $data[$locale->value] ?? null;
            if (is_array($fields) && filled(trim((string) ($fields['title'] ?? '')))) {
                $versions[$locale->value] = $this->cleanVersion($fields);
            }
        }

        return $versions;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, ?string>
     */
    private function cleanVersion(array $fields): array
    {
        $title = trim((string) $fields['title']);

        return [
            'title' => $title,
            'slug' => Slugger::make((string) ($fields['slug'] ?? '')) ?: Slugger::make($title),
            'excerpt' => $this->nullIfBlank($fields['excerpt'] ?? null),
            'body' => $this->cleanBody($fields['body'] ?? null),
            'hero_caption' => $this->nullIfBlank($fields['hero_caption'] ?? null),
            'meta_description' => $this->nullIfBlank($fields['meta_description'] ?? null),
        ];
    }

    private function cleanBody(mixed $body): ?string
    {
        $html = is_string($body) ? $body : '';
        $hasContent = trim(strip_tags($html)) !== '' || str_contains($html, '<img') || str_contains($html, 'customBlock');

        return $hasContent ? HtmlSanitizer::clean($html) : null;
    }

    private function nullIfBlank(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function processHeroImage(Article $article): void
    {
        foreach (['hero_image', 'hero_image_en'] as $column) {
            if (filled($article->{$column}) && ($article->wasRecentlyCreated || $article->wasChanged($column))) {
                HeroImages::process($article->{$column});
            }
        }

        // Every picture of the story joins the picture library, so it can be reused instead of uploaded again.
        MediaLibrary::registerArticle($article->load(['translations', 'tags.translations']), auth()->user());
    }
}
