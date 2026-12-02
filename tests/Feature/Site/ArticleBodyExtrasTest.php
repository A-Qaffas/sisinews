<?php

namespace Tests\Feature\Site;

use App\Enums\Locale;
use App\Support\Html\ReaderCaptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Site\Concerns\MakesStories;
use Tests\TestCase;

/** Tables and picture captions in a story body, as readers get them (2026-12-02). */
class ArticleBodyExtrasTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    public function test_a_table_in_a_story_reaches_the_reader(): void
    {
        $t = $this->makeStory(Locale::Ar, attributes: [
            'body' => '<p>أسعار اليوم:</p><table><colgroup><col style="min-width: 25px"></colgroup><tbody><tr><th colspan="1" rowspan="1"><p>العيار</p></th><th><p>السعر</p></th></tr>'
                .'<tr><td><p>21</p></td><td style="color:red" onclick="x()"><p>3,950 جنيه</p></td></tr></tbody></table>',
        ]);

        $this->get($t->url())
            ->assertOk()
            ->assertSee('<table><tbody><tr><th colspan="1" rowspan="1"><p>العيار</p></th>', false)
            ->assertSee('<td><p>3,950 جنيه</p></td>', false)
            ->assertDontSee('onclick', false)
            ->assertDontSee('min-width: 25px', false);
    }

    public function test_a_picture_with_a_caption_is_printed_with_the_caption_under_it(): void
    {
        $t = $this->makeStory(Locale::Ar, attributes: [
            'body' => '<p>نص</p><img src="/storage/articles/inline/a.jpg" alt="سبائك &lt;ذهب&gt; في الصاغة"><p>بقية</p>',
        ]);

        $this->get($t->url())
            ->assertOk()
            ->assertSee('<figure><img src="/storage/articles/inline/a.jpg" alt="سبائك &lt;ذهب&gt; في الصاغة"><figcaption dir="auto">سبائك &lt;ذهب&gt; في الصاغة</figcaption></figure>', false);
    }

    public function test_captions_are_added_only_where_a_picture_stands_alone(): void
    {
        $alone = '<p><img src="/a.jpg" alt="وحدها"></p>';
        $this->assertSame('<figure><img src="/a.jpg" alt="وحدها"><figcaption dir="auto">وحدها</figcaption></figure>', ReaderCaptions::apply($alone));

        foreach ([
            'no caption' => '<p>x</p><img src="/a.jpg" alt="">',
            'in a link' => '<p><a href="/x"><img src="/a.jpg" alt="رابط"></a></p>',
            'in a sentence' => '<p>قبل <img src="/a.jpg" alt="داخل"> بعد</p>',
            'in a table' => '<table><tbody><tr><td><img src="/a.jpg" alt="خلية"></td></tr></tbody></table>',
            'no picture' => '<p>عربي &amp; English</p>',
        ] as $case => $html) {
            $this->assertSame($html, ReaderCaptions::apply($html), $case);
        }

        $this->assertSame('', ReaderCaptions::apply(null));
    }

    public function test_the_rest_of_the_body_is_kept_byte_for_byte_and_arabic_is_not_turned_into_entities(): void
    {
        $html = '<h2>عنوان</h2><p dir="ltr" lang="en">An <strong>English</strong> line &amp; more</p><img src="/a.jpg" alt="صورة"><ul><li>بند</li></ul>';

        $this->assertSame(
            '<h2>عنوان</h2><p dir="ltr" lang="en">An <strong>English</strong> line &amp; more</p><figure><img src="/a.jpg" alt="صورة"><figcaption dir="auto">صورة</figcaption></figure><ul><li>بند</li></ul>',
            ReaderCaptions::apply($html),
        );
    }
}
