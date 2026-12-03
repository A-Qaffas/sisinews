<?php

namespace Tests\Feature\Admin;

use App\Enums\Locale;
use App\Enums\TranslationStatus;
use App\Filament\Resources\Articles\Pages\ListArticles;
use App\Models\Article;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/** The WordPress-like story list and its in-row quick edit (asked for on 2026-12-02). */
class StoryListTest extends AdminTestCase
{
    private function views(Article $article, Locale $locale, int $views, string $day = '2026-11-30'): void
    {
        $id = $this->version($article, $locale)->getKey();
        DB::table('article_daily_views')->insert(['article_translation_id' => $id, 'day' => $day, 'views' => $views]);
        DB::table('article_translations')->where('id', $id)->increment('view_count', $views);
    }

    /** Opens the row's quick edit, fills it and presses Save, as a reviewer does in the list. */
    private function quickEdit(Article $article, array $data): Testable
    {
        return Livewire::test(ListArticles::class)
            ->callAction(TestAction::make('quickEdit')->table($article))
            ->assertSet('quickEditId', $article->getKey())
            ->fillForm($data, 'quickEditForm')
            ->call('saveQuickEdit')
            ->assertHasNoFormErrors(form: 'quickEditForm');
    }

    public function test_quick_edit_opens_inside_the_row_and_cancel_closes_it(): void
    {
        $editor = User::factory()->editor()->create();
        $article = $this->story($editor, TranslationStatus::Draft, null);
        $other = $this->story($editor, TranslationStatus::Draft, null);
        $this->actingAs($editor);

        Livewire::test(ListArticles::class)
            ->assertDontSeeHtml('sisi-qe-panel')
            ->callAction(TestAction::make('quickEdit')->table($article))
            ->assertSeeHtml('sisi-qe-panel')
            ->assertSee($this->version($article, Locale::Ar)->title)
            ->assertSchemaStateSet(['ar_title' => $this->version($article, Locale::Ar)->title, 'ar_status' => 'keep'], 'quickEditForm')
            ->callAction(TestAction::make('quickEdit')->table($other))
            ->assertSet('quickEditId', $other->getKey())
            ->call('cancelQuickEdit')
            ->assertSet('quickEditId', null)
            ->assertDontSeeHtml('sisi-qe-panel');
    }

    public function test_a_forged_row_id_opens_and_saves_nothing(): void
    {
        $section = $this->category();
        $journalist = $this->journalistIn($section);
        $article = $this->story($journalist, TranslationStatus::Draft, null, $section);
        $title = $this->version($article, Locale::Ar)->title;
        $this->actingAs($journalist);

        Livewire::test(ListArticles::class)
            ->call('openQuickEdit', $article->getKey())
            ->assertForbidden();

        Livewire::test(ListArticles::class)
            ->set('quickEditId', $article->getKey())
            ->assertDontSeeHtml('sisi-qe-panel')
            ->set('quickEditData', ['ar_title' => 'forged', 'ar_status' => 'publish', 'category_id' => $section->getKey()])
            ->call('saveQuickEdit');

        $this->assertSame($title, $this->version($article, Locale::Ar)->title);
        $this->assertSame(TranslationStatus::Draft, $this->version($article, Locale::Ar)->status);
    }

    public function test_the_list_shows_title_section_author_status_views_and_date(): void
    {
        $editor = User::factory()->editor()->create();
        $author = User::factory()->journalist()->create(['name' => 'Salma']);
        $article = $this->story($author, TranslationStatus::Published, TranslationStatus::Draft, $this->section('Economy', 'اقتصاد'));
        $this->views($article, Locale::Ar, 120);
        $this->views($article, Locale::Ar, 5, '2026-12-01');
        $this->views($article, Locale::En, 7);
        $this->actingAs($editor);

        Livewire::test(ListArticles::class)
            ->assertTableColumnStateSet('title', $this->version($article, Locale::Ar)->title, $article)
            ->assertTableColumnStateSet('category', 'Economy', $article)
            ->assertTableColumnStateSet('author.name', 'Salma', $article)
            ->assertTableColumnStateSet('views_total', 132, $article)
            ->assertTableColumnFormattedStateSet('views_total', '132', $article)
            ->assertTableColumnHasDescription('date', 'Published', $article)
            ->assertTableColumnExists('versions');
    }

    public function test_views_are_shown_compact_like_on_the_site(): void
    {
        $editor = User::factory()->editor()->create();
        $article = $this->story($editor, TranslationStatus::Published, null);
        $this->views($article, Locale::Ar, 1234);
        $this->actingAs($editor);

        Livewire::test(ListArticles::class)
            ->assertTableColumnFormattedStateSet('views_total', '1.2K', $article);
    }

    public function test_a_story_never_published_is_dated_by_its_last_edit(): void
    {
        $editor = User::factory()->editor()->create();
        $article = $this->story($editor, TranslationStatus::Draft, null);
        $this->actingAs($editor);

        Livewire::test(ListArticles::class)
            ->assertTableColumnHasDescription('date', 'Last edited', $article)
            ->assertTableColumnStateSet('views_total', 0, $article);
    }

    public function test_sorting_by_views_and_by_date(): void
    {
        $this->actingAs(User::factory()->editor()->create());
        $author = User::factory()->editor()->create();
        $old = $this->story($author, TranslationStatus::Published, null);
        $this->version($old, Locale::Ar)->forceFill(['published_at' => now()->subDays(10)])->save();
        $new = $this->story($author, TranslationStatus::Draft, null);
        $mid = $this->story($author, TranslationStatus::Published, null);
        $this->version($mid, Locale::Ar)->forceFill(['published_at' => now()->subDays(2)])->save();
        Article::query()->whereKey($new->getKey())->update(['updated_at' => now()->subDay()]);
        $this->views($old, Locale::Ar, 50);
        $this->views($mid, Locale::Ar, 9);

        Livewire::test(ListArticles::class)
            ->assertCanSeeTableRecords([$new, $mid, $old], inOrder: true)
            ->sortTable('views_total', 'desc')
            ->assertCanSeeTableRecords([$old, $mid, $new], inOrder: true)
            ->sortTable('date', 'asc')
            ->assertCanSeeTableRecords([$old, $mid, $new], inOrder: true);
    }

    public function test_the_date_filter_keeps_whole_cairo_days(): void
    {
        $this->actingAs(User::factory()->editor()->create());
        $author = User::factory()->editor()->create();
        $inside = $this->story($author, TranslationStatus::Published, null);
        // 23:30 in Cairo on 1 December is 21:30 UTC; 00:30 on 2 December is 22:30 UTC.
        $this->version($inside, Locale::Ar)->forceFill(['published_at' => '2026-12-01 21:30:00'])->save();
        $outside = $this->story($author, TranslationStatus::Published, null);
        $this->version($outside, Locale::Ar)->forceFill(['published_at' => '2026-12-01 22:30:00'])->save();

        Livewire::test(ListArticles::class)
            ->filterTable('date', ['from' => '2026-12-01', 'until' => '2026-12-01'])
            ->assertCanSeeTableRecords([$inside])
            ->assertCanNotSeeTableRecords([$outside]);
    }

    public function test_quick_edit_is_for_reviewers_only(): void
    {
        $section = $this->category();
        $journalist = $this->journalistIn($section);
        $own = $this->story($journalist, TranslationStatus::Draft, null, $section);

        $this->actingAs($journalist);
        Livewire::test(ListArticles::class)->assertActionHidden(TestAction::make('quickEdit')->table($own));

        $this->actingAs(User::factory()->editor()->create());
        Livewire::test(ListArticles::class)->assertActionVisible(TestAction::make('quickEdit')->table($own));
    }

    public function test_a_reviewer_changes_headline_section_and_author_and_publishes_from_the_list(): void
    {
        $from = $this->section('Economy', 'اقتصاد');
        $to = $this->section('Sport', 'رياضة');
        $journalist = $this->journalistIn($from);
        $other = User::factory()->journalist()->create();
        $article = $this->story($journalist, TranslationStatus::InReview, TranslationStatus::Draft, $from);
        $this->version($article, Locale::Ar)->forceFill(['slug' => ''])->save();
        $arBefore = $this->version($article, Locale::Ar)->only(['body', 'excerpt']);
        $this->actingAs(User::factory()->editor()->create());

        $this->quickEdit($article, [
            'ar_title' => 'عنوان جديد',
            'category_id' => $to->getKey(),
            'author_id' => $other->getKey(),
            'ar_status' => 'publish',
            'en_status' => 'keep',
        ])->assertSet('quickEditId', null);

        $article->refresh();
        $ar = $this->version($article, Locale::Ar);
        $this->assertSame('عنوان جديد', $ar->title);
        $this->assertSame($arBefore, $ar->only(['body', 'excerpt']), 'the rest of the text is untouched');
        $this->assertSame($to->getKey(), $article->category_id);
        $this->assertSame($other->getKey(), $article->author_id);
        $this->assertSame(TranslationStatus::Published, $ar->status);
        $this->assertSame(['approve'], $ar->statusChanges()->pluck('transition')->map(fn ($t) => $t->value)->all(), 'the move is audited');
        $this->assertSame(TranslationStatus::Draft, $this->version($article, Locale::En)->status);
    }

    public function test_a_reviewer_takes_a_published_story_back_to_draft(): void
    {
        $editor = User::factory()->editor()->create();
        $article = $this->story($editor, TranslationStatus::Published, null);
        $article->forceFill(['is_breaking' => true, 'breaking_until' => now()->addHour()])->save();
        $this->actingAs($editor);

        $this->quickEdit($article, ['ar_status' => 'draft']);

        $ar = $this->version($article, Locale::Ar);
        $this->assertSame(TranslationStatus::Draft, $ar->status);
        $this->assertNull($ar->published_at);
        $this->assertSame(['archive', 'reopen'], $ar->statusChanges()->reorder('id')->pluck('transition')->map(fn ($t) => $t->value)->all());
        $this->assertNotNull($article->fresh()->breaking_until, 'the quick edit leaves the breaking flag alone');
    }

    public function test_an_incomplete_version_is_not_published_and_says_why(): void
    {
        $editor = User::factory()->editor()->create();
        $article = $this->story($editor, TranslationStatus::Draft, null);
        $this->version($article, Locale::Ar)->forceFill(['body' => null])->save();
        $this->actingAs($editor);

        $this->quickEdit($article, ['ar_status' => 'publish'])
            ->assertNotified('Nothing was changed')
            ->assertSet('quickEditId', $article->getKey());

        $this->assertSame(TranslationStatus::Draft, $this->version($article, Locale::Ar)->status);
    }
}
