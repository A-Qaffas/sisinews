<?php

namespace Tests\Feature;

use App\Enums\VideoProvider;
use App\Support\Video\VideoBlocks;
use App\Translation\GeminiTranslator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The automatic English edition sends the Arabic body to Gemini. Videos travel as plain tokens and come back as the
 * same placeholders, whatever the model does with the HTML around them.
 */
class VideoTranslationTest extends TestCase
{
    private const GEMINI = 'generativelanguage.googleapis.com/*';

    private const YT = 'dQw4w9WgXcQ';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.translator.gemini_key' => 'test-key', 'services.translator.model' => null]);
    }

    /** A fake model that "translates" by passing the body through $translate. */
    private function fakeGemini(callable $translate): void
    {
        Http::fake([self::GEMINI => function (Request $request) use ($translate) {
            preg_match('#<story>\n(.*)\n</story>#s', (string) data_get($request->data(), 'contents.0.parts.0.text'), $m);
            $story = json_decode($m[1], true);
            $english = ['title' => 'Video story', 'excerpt' => '', 'body' => $translate($story['body']), 'hero_caption' => '', 'meta_description' => ''];

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($english)]]]]]]);
        }]);
    }

    private function arabicBody(): string
    {
        return '<p>نص عربي</p>'.VideoBlocks::placeholder(VideoProvider::YouTube, self::YT)
            .'<p>فقرة ثانية</p>'.VideoBlocks::placeholder(VideoProvider::InstagramReel, 'C1a2B3c4D5e');
    }

    public function test_video_placeholders_come_back_unchanged_in_place(): void
    {
        $this->fakeGemini(fn (string $body) => str_replace(['نص عربي', 'فقرة ثانية'], ['Arabic text', 'Second paragraph'], $body));

        $english = app(GeminiTranslator::class)->toEnglish(['title' => 'عنوان', 'body' => $this->arabicBody()]);

        $this->assertSame(
            '<p>Arabic text</p>'.VideoBlocks::placeholder(VideoProvider::YouTube, self::YT)
            .'<p>Second paragraph</p>'.VideoBlocks::placeholder(VideoProvider::InstagramReel, 'C1a2B3c4D5e'),
            $english['body'],
        );
    }

    public function test_the_model_never_sees_the_placeholder_or_the_video_link(): void
    {
        $this->fakeGemini(fn (string $body) => $body);

        app(GeminiTranslator::class)->toEnglish(['title' => 'عنوان', 'body' => $this->arabicBody()]);

        Http::assertSent(function (Request $request): bool {
            $text = (string) data_get($request->data(), 'contents.0.parts.0.text');

            return ! str_contains($text, 'customBlock') && ! str_contains($text, self::YT) && str_contains($text, 'sisivideo');
        });
    }

    public function test_a_video_the_model_dropped_is_put_back_at_the_end(): void
    {
        $this->fakeGemini(fn (string $body) => '<p>Arabic text only</p>');

        $english = app(GeminiTranslator::class)->toEnglish(['title' => 'عنوان', 'body' => $this->arabicBody()]);

        $this->assertSame(
            [VideoProvider::YouTube, VideoProvider::InstagramReel],
            VideoBlocks::providers($english['body']),
        );
    }

    public function test_the_stored_english_body_keeps_the_placeholders_through_the_sanitizer(): void
    {
        $this->fakeGemini(fn (string $body) => str_replace('نص عربي', 'Arabic text', $body));

        $english = app(GeminiTranslator::class)->toEnglish(['title' => 'عنوان', 'body' => $this->arabicBody()]);

        $this->assertSame($english['body'], \App\Support\HtmlSanitizer::clean($english['body']));
    }
}
