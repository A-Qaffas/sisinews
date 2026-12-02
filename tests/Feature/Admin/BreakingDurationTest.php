<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\Articles\Support\ArticleWriter;
use App\Filament\Resources\Articles\Support\BreakingDuration;
use App\Models\Article;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

/** The editor picks how long a story stays in the breaking bar; the flag always runs out by itself. */
class BreakingDurationTest extends AdminTestCase
{
    private function editor(): User
    {
        return User::factory()->admin()->create();
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function durations(): array
    {
        return ['30 minutes' => ['30', 30], '1 hour' => ['60', 60], '2 hours' => ['120', 120], '3 hours' => ['180', 180]];
    }

    #[DataProvider('durations')]
    public function test_a_ready_made_duration_ends_the_flag_that_long_from_now(string $choice, int $minutes): void
    {
        $this->freezeTime();
        $this->actingAs($this->editor());

        Livewire::test(CreateArticle::class)
            ->fillForm([
                'category_id' => $this->category()->getKey(),
                'ar' => ['title' => 'خبر عاجل', 'body' => '<p>نص</p>'],
                'is_breaking' => true,
                'breaking_for' => $choice,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::query()->sole();
        $this->assertTrue($article->is_breaking);
        $this->assertSame(now()->addMinutes($minutes)->toDateTimeString(), $article->breaking_until->toDateTimeString());
    }

    public function test_the_form_offers_the_durations_with_two_hours_preselected(): void
    {
        $this->actingAs($this->editor());

        Livewire::test(CreateArticle::class)
            ->fillForm(['is_breaking' => true])
            ->assertFormFieldVisible('breaking_for')
            ->assertFormFieldHidden('breaking_until')
            ->assertFormSet(['breaking_for' => '120'])
            ->fillForm(['breaking_for' => BreakingDuration::CUSTOM])
            ->assertFormFieldVisible('breaking_until');
    }

    public function test_a_custom_end_time_must_be_in_the_future(): void
    {
        $this->actingAs($this->editor());
        $base = [
            'category_id' => $this->category()->getKey(),
            'ar' => ['title' => 'خبر', 'body' => '<p>نص</p>'],
            'is_breaking' => true,
            'breaking_for' => BreakingDuration::CUSTOM,
        ];

        Livewire::test(CreateArticle::class)
            ->fillForm([...$base, 'breaking_until' => now()->subHour()->toDateTimeString()])
            ->call('create')
            ->assertHasFormErrors(['breaking_until']);
        $this->assertSame(0, Article::query()->count());

        $until = now()->addHours(5)->startOfMinute();
        Livewire::test(CreateArticle::class)
            ->fillForm([...$base, 'breaking_until' => $until->copy()->timezone('Africa/Cairo')->toDateTimeString()])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame($until->toDateTimeString(), Article::query()->sole()->breaking_until->toDateTimeString());
    }

    public function test_saving_a_story_already_in_the_bar_keeps_its_end_unless_the_editor_picks_a_new_one(): void
    {
        $this->freezeTime();
        $editor = $this->editor();
        $this->actingAs($editor);
        $article = $this->story($editor);
        $article->update(['is_breaking' => true, 'breaking_until' => now()->addMinutes(40)]);

        Livewire::test(EditArticle::class, ['record' => $article->getKey()])
            ->assertFormSet(['breaking_for' => BreakingDuration::KEEP])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(now()->addMinutes(40)->toDateTimeString(), $article->fresh()->breaking_until->toDateTimeString());

        Livewire::test(EditArticle::class, ['record' => $article->getKey()])
            ->fillForm(['breaking_for' => '180'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(now()->addHours(3)->toDateTimeString(), $article->fresh()->breaking_until->toDateTimeString());
    }

    public function test_clearing_the_flag_clears_the_end_time(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor);
        $article = $this->story($editor);
        $article->update(['is_breaking' => true, 'breaking_until' => now()->addHour()]);

        Livewire::test(EditArticle::class, ['record' => $article->getKey()])
            ->fillForm(['is_breaking' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $article->refresh();
        $this->assertFalse($article->is_breaking);
        $this->assertNull($article->breaking_until);
    }

    public function test_a_crafted_duration_is_refused_and_a_request_without_one_gets_the_default(): void
    {
        $this->freezeTime();
        $editor = $this->editor();
        $article = $this->story($editor);
        $writer = app(ArticleWriter::class);

        foreach (['100000', BreakingDuration::KEEP] as $choice) {
            // "keep" means nothing for a story that is not in the bar: refused, never turned into "forever".
            try {
                $writer->update($article->fresh(), ['is_breaking' => true, 'breaking_for' => $choice], $editor);
                $this->fail("[{$choice}] must be refused");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('data.breaking_for', $e->errors());
            }
        }
        $this->assertFalse($article->fresh()->is_breaking);

        $writer->update($article->fresh(), ['is_breaking' => true], $editor);
        $this->assertSame(now()->addMinutes(BreakingDuration::DEFAULT_MINUTES)->toDateTimeString(), $article->fresh()->breaking_until->toDateTimeString());
    }
}
