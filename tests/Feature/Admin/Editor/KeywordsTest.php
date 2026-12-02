<?php

namespace Tests\Feature\Admin\Editor;

use App\Enums\TranslationStatus;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\Articles\Support\ArticleWriter;
use App\Filament\Support\Taxonomy\TagKeywords;
use App\Filament\Support\Taxonomy\TagWriter;
use App\Models\Article;
use App\Models\Tag;
use Livewire\Livewire;
use Tests\Feature\Admin\AdminTestCase;

/**
 * One keyword box (2026-12-02): type-ahead over the existing keywords, Enter adds, a new word becomes a keyword on
 * save. No dialog, no AI.
 */
class KeywordsTest extends AdminTestCase
{
    private function tag(?string $en, ?string $ar): Tag
    {
        return app(TagWriter::class)->findOrCreate($en, $ar);
    }

    public function test_the_box_offers_every_existing_keyword_in_both_languages(): void
    {
        $this->tag('Gold', 'الذهب');
        $this->tag(null, 'البورصة');
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        $box = Livewire::test(CreateArticle::class)->instance()->form->getComponent('tag_names');

        $this->assertEqualsCanonicalizing(['Gold', 'الذهب', 'البورصة'], $box->getSuggestions());
        $this->assertContains('Enter', $box->getSplitKeys());
    }

    public function test_names_are_matched_to_existing_keywords_and_new_ones_are_created_once(): void
    {
        $gold = $this->tag('Gold', 'الذهب');

        $ids = TagKeywords::resolve(['gold', ' الذهب ', 'Gold prices', 'أسعار  الذهب', 'أسعار الذهب', '', '!!!']);

        $this->assertSame($gold->getKey(), $ids[0]);
        $this->assertCount(3, $ids, 'gold and الذهب are the same keyword; the doubled space is the same name');
        $this->assertSame(3, Tag::query()->count());
        $this->assertSame('Gold prices', Tag::query()->find($ids[1])->translations->sole()->name);
        $this->assertSame('ar', Tag::query()->find($ids[2])->translations->sole()->locale->value);
    }

    public function test_a_story_keeps_at_most_twenty_keywords(): void
    {
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->fillForm([
                'category_id' => $category->getKey(),
                'ar' => ['title' => 'خبر'],
                'tag_names' => array_map(fn (int $i): string => "كلمة {$i}", range(1, 21)),
            ])
            ->call('create')
            ->assertHasFormErrors(['tag_names']);

        $this->assertSame(0, Article::query()->count());
    }

    public function test_editing_shows_the_keywords_by_name_and_removing_one_detaches_it(): void
    {
        $author = $this->journalistIn($section = $this->category());
        $article = $this->story($author, TranslationStatus::Draft, null, $section);
        $article->tags()->attach([$this->tag('Gold', 'الذهب')->getKey(), $this->tag('Cairo', null)->getKey()]);
        $this->actingAs($author);

        Livewire::test(EditArticle::class, ['record' => $article->getKey()])
            ->assertSchemaStateSet(['tag_names' => ['Gold', 'Cairo']])
            ->fillForm(['tag_names' => ['Cairo']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['Cairo'], $article->fresh()->tags->map(fn (Tag $t) => $t->translations->first()->name)->all());
    }

    public function test_the_suggestion_chips_carry_the_keyword_list_and_are_hidden_on_a_locked_story(): void
    {
        $this->tag('Gold', 'الذهب');
        $author = $this->journalistIn($section = $this->category());
        $this->actingAs($author);

        Livewire::test(CreateArticle::class)
            ->assertSee('sisi-keyword-chips', false)
            ->assertSee('Add the selected words as a keyword:');

        $locked = $this->story($author, TranslationStatus::InReview, null, $section);
        Livewire::test(EditArticle::class, ['record' => $locked->getKey()])
            ->assertDontSee('sisi-keyword-chips', false);
    }

    public function test_a_journalist_cannot_change_keywords_on_a_story_they_cannot_edit(): void
    {
        $author = $this->journalistIn($section = $this->category());
        $article = $this->story($author, TranslationStatus::InReview, null, $section);
        $article->tags()->attach($this->tag('Gold', null));

        app(ArticleWriter::class)->update($article, ['tag_names' => ['Hacked']], $author);

        $this->assertSame(['Gold'], $article->fresh()->tags->map(fn (Tag $t) => $t->translations->first()->name)->all());
        $this->assertSame(1, Tag::query()->count(), 'no keyword is created from a refused save');
    }
}
