<?php

/*
 * One-off for the AdSense update (feat/adsense).
 *
 * The live privacy and about pages still say "no advertising", while the site has carried the Google AdSense tag since
 * 2026-11-16. AdSense requires a privacy policy that discloses Google's and other vendors' advertising cookies and how
 * to opt out (support.google.com/adsense/answer/1348695), and the pages must not contradict what the site does.
 * This adds an "Advertising" section to the privacy page and brings three privacy sentences and two about-page bullets
 * up to date, in both languages. PageSeeder never touches a page that exists, so the deploy alone cannot do this;
 * database/pages/pages.json carries exactly the same text for fresh installs (and the new Contact page, which the
 * deploy's db:seed creates by itself because its slug is new).
 *
 * The wording needs the OWNER'S APPROVAL before it is written, and it writes to the production database, so run it
 * only with the owner's go-ahead. From the project folder in Git Bash:
 *
 *   ssh wxr46gn9f7ld@92.205.88.46 'cd ~/sisi.news && DRY_RUN=1 php' < deploy/one-off/2026-12-03-adsense-pages.php   # report only
 *   ssh wxr46gn9f7ld@92.205.88.46 'cd ~/sisi.news && php' < deploy/one-off/2026-12-03-adsense-pages.php             # write
 *
 * Safe to run again: each change is made only while it is missing, so a second run reports "Nothing to change".
 * It saves through the PageTranslation model, so the body passes HtmlSanitizer and the footer cache is cleared.
 * Exit code 1 when something has to be checked by hand (a page or a sentence was not found); read the printed lines.
 *
 * tests/Feature/Deploy/AdsensePagesOneOffTest.php loads this file with SISI_ONE_OFF_LIBRARY_ONLY defined, so only the
 * functions below are declared and nothing runs.
 */

use App\Models\Page;
use App\Models\PageTranslation;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (! function_exists('sisi_adsense_pages_texts')) {
    /**
     * The proposed wording, per page and language. `section` (privacy only) goes before the heading `before`, unless a
     * heading `heading` is already there. Each `replace` pair swaps one sentence or list item, matched whole.
     *
     * @return array<string, array<string, array{section?: array{heading: string, before: string, html: string}, replace: list<array{0: string, 1: string}>}>>
     */
    function sisi_adsense_pages_texts(): array
    {
        return [
            'privacy' => [
                'en' => [
                    'section' => [
                        'heading' => 'Advertising',
                        'before' => 'What we do not collect',
                        'html' => implode("\n", [
                            '<h2>Advertising</h2>',
                            '<p>Some of our pages show advertisements, always under the label “Advertisement”. Some are our own (for Silka Group and its businesses): plain pictures with a link, sent from our own server. Others are served by Google AdSense, Google’s advertising service.</p>',
                            '<p>On pages that carry Google ads, your browser loads Google’s advertising code directly from Google. Third-party vendors, including Google, use cookies to serve ads based on your prior visits to this website or other websites. Google’s use of advertising cookies enables it and its partners to serve ads to you based on your visit to this site and/or other sites on the Internet. Google receives what any website receives from your browser, such as your IP address and browser and device details, and the page you are reading. Google explains how it uses this information at <a href="https://policies.google.com/technologies/partner-sites">policies.google.com/technologies/partner-sites</a>.</p>',
                            '<p>You may opt out of personalised advertising in Google’s <a href="https://adssettings.google.com">Ads Settings</a>, and opt out of some third-party vendors’ use of cookies for personalised advertising at <a href="https://www.aboutads.info/choices/">www.aboutads.info</a> (in Europe, <a href="https://www.youronlinechoices.eu/">www.youronlinechoices.eu</a>). Visitors from the European Economic Area, the United Kingdom and Switzerland are asked for their choice in a consent message from Google before any personalised ad is shown, and can change it at any time. That message names the ad networks and vendors that may serve ads through Google.</p>',
                            '<p>Advertisers have no say in what we report.</p>',
                        ]),
                    ],
                    'replace' => [
                        [
                            'No advertising, advertising cookies or analytics and tracking services of our own. Our pages do not load advertising or tracking code from other companies, with one exception that you control: a YouTube or Vimeo player, which loads only after you press play (see “Live video” above). If you click a share link, or a link to watch a broadcast on YouTube or Vimeo, that service’s own policy applies.',
                            'No analytics or tracking services of our own. Our pages load code from other companies in two cases only: Google’s advertising code, on pages that carry Google ads (see “Advertising” above), and a YouTube or Vimeo player, which loads only after you press play (see “Live video” above). If you click a share link, or a link to watch a broadcast on YouTube or Vimeo, that service’s own policy applies.',
                        ],
                        [
                            'If we change what we collect, for example by adding analytics, advertising or reader accounts, we will update this page first and say what has changed.',
                            'If we change what we collect, for example by adding analytics or reader accounts, we will update this page first and say what has changed.',
                        ],
                    ],
                ],
                'ar' => [
                    'section' => [
                        'heading' => 'الإعلانات',
                        'before' => 'ما لا نجمعه',
                        'html' => implode("\n", [
                            '<h2>الإعلانات</h2>',
                            '<p>تعرض بعض صفحاتنا إعلانات، وتظهر دائمًا تحت كلمة «إعلان». بعضها إعلانات خاصة بنا (لمجموعة Silka Group وشركاتها)، وهي صور بسيطة مع رابط يرسلها خادمنا. وبعضها تعرضه خدمة Google AdSense، خدمة الإعلانات التابعة لشركة جوجل.</p>',
                            '<p>وفي الصفحات التي تحمل إعلانات جوجل يجلب متصفحك شيفرة جوجل الإعلانية منها مباشرةً. ويستخدم موردون من أطراف ثالثة، منهم جوجل، ملفات تعريف الارتباط لعرض إعلانات بناءً على زياراتك السابقة لهذا الموقع أو لمواقع أخرى. ويتيح استخدام جوجل لملفات تعريف الارتباط الإعلانية لها ولشركائها عرض إعلانات عليك بناءً على زيارتك لهذا الموقع و/أو لمواقع أخرى على الإنترنت. وتتلقى جوجل ما يتلقاه أي موقع من متصفحك، كعنوان IP وبيانات المتصفح والجهاز، والصفحة التي تقرؤها. وتشرح جوجل كيف تستخدم هذه المعلومات في <a href="https://policies.google.com/technologies/partner-sites?hl=ar">policies.google.com/technologies/partner-sites</a>.</p>',
                            '<p>ويمكنك إيقاف الإعلانات المخصّصة من <a href="https://adssettings.google.com">إعدادات الإعلانات في جوجل</a>، كما يمكنك إيقاف استخدام بعض الموردين من الأطراف الثالثة لملفات تعريف الارتباط للإعلانات المخصّصة من <a href="https://www.aboutads.info/choices/">www.aboutads.info</a> (وفي أوروبا من <a href="https://www.youronlinechoices.eu/">www.youronlinechoices.eu</a>). ويُسأل الزوار من المنطقة الاقتصادية الأوروبية والمملكة المتحدة وسويسرا عن اختيارهم عبر رسالة موافقة من جوجل قبل عرض أي إعلان مخصّص، ويمكنهم تغيير اختيارهم في أي وقت. وتسمّي رسالة الموافقة هذه شبكات الإعلان والموردين الذين قد يعرضون إعلانات عبر جوجل.</p>',
                            '<p>ولا يؤثر المعلنون في ما ننشره من أخبار.</p>',
                        ]),
                    ],
                    'replace' => [
                        [
                            'لا إعلانات ولا ملفات تعريف ارتباط إعلانية ولا خدمات تحليل أو تتبّع خاصة بنا. ولا تحمّل صفحاتنا شيفرات إعلانية أو شيفرات تتبّع من شركات أخرى، إلا في حالة واحدة يعود القرار فيها إليك: مشغّل يوتيوب أو فيميو، ولا يُحمَّل إلا بعد أن تضغط زر التشغيل (انظر «البث المباشر» أعلاه). وإذا نقرت على رابط مشاركة، أو على رابط لمشاهدة البث على يوتيوب أو فيميو، انتقلت إلى تلك الخدمة وانطبقت عليك سياستها.',
                            'لا خدمات تحليل أو تتبّع خاصة بنا. ولا تحمّل صفحاتنا شيفرات من شركات أخرى إلا في حالتين: شيفرة جوجل الإعلانية في الصفحات التي تحمل إعلانات جوجل (انظر «الإعلانات» أعلاه)، ومشغّل يوتيوب أو فيميو، ولا يُحمَّل إلا بعد أن تضغط زر التشغيل (انظر «البث المباشر» أعلاه). وإذا نقرت على رابط مشاركة، أو على رابط لمشاهدة البث على يوتيوب أو فيميو، انتقلت إلى تلك الخدمة وانطبقت عليك سياستها.',
                        ],
                        [
                            'إذا غيّرنا ما نجمعه، كأن نضيف خدمة تحليل أو إعلانات أو حسابات للقرّاء، حدّثنا هذه الصفحة أولًا وبيّنا بوضوح ما تغيّر.',
                            'إذا غيّرنا ما نجمعه، كأن نضيف خدمة تحليل أو حسابات للقرّاء، حدّثنا هذه الصفحة أولًا وبيّنا بوضوح ما تغيّر.',
                        ],
                    ],
                ],
            ],
            'about' => [
                'en' => [
                    'replace' => [
                        [
                            'No advertising.',
                            'Advertising, always labelled “Advertisement” and kept apart from the news; advertisers have no say in what we report.',
                        ],
                        [
                            'No analytics or tracking services. We count how often each story is read on our own server.',
                            'No analytics service of our own: we count how often each story is read on our own server. Google, which serves some of our ads, uses cookies as our Privacy policy explains.',
                        ],
                    ],
                ],
                'ar' => [
                    'replace' => [
                        [
                            'لا إعلانات.',
                            'إعلانات تظهر دائمًا تحت كلمة «إعلان» ومنفصلة عن الأخبار، ولا يؤثر المعلنون في ما ننشره.',
                        ],
                        [
                            'لا خدمات تحليل أو تتبّع. ونحصي عدد قراءات كل مادة على خادمنا نحن.',
                            'لا خدمات تحليل خاصة بنا، فنحن نحصي عدد قراءات كل مادة على خادمنا. أما جوجل، التي تعرض بعض إعلاناتنا، فتستخدم ملفات تعريف الارتباط كما تشرح «سياسة الخصوصية».',
                        ],
                    ],
                ],
            ],
        ];
    }

    /** A regex fragment for $text in which any run of whitespace matches any other (the panel's editor reflows HTML). */
    function sisi_adsense_pages_pattern(string $text): string
    {
        return implode('\s+', array_map(fn (string $word): string => preg_quote($word, '~'), preg_split('/\s+/u', trim($text))));
    }

    /**
     * Applies the changes for one page and language. Each one is made only while it is missing, so a second pass
     * returns the same body. A sentence is matched only as the whole text of an element (between ">" and "<").
     *
     * @return array{0: string, 1: list<string>} the new body and one note per change, "CHECK BY HAND" when something was not found
     */
    function sisi_adsense_pages_apply(string $body, string $slug, string $locale): array
    {
        $text = sisi_adsense_pages_texts()[$slug][$locale] ?? null;
        if ($text === null) {
            return [$body, ["CHECK BY HAND: no wording for {$slug} in \"{$locale}\""]];
        }

        $notes = [];

        if (isset($text['section'])) {
            $section = $text['section'];
            if (preg_match('~<h2\b[^>]*>\s*'.sisi_adsense_pages_pattern($section['heading']).'\s*</h2>~u', $body) === 1) {
                $notes[] = 'the "'.$section['heading'].'" section is already there';
            } elseif (preg_match('~<h2\b[^>]*>\s*'.sisi_adsense_pages_pattern($section['before']).'\s*</h2>~u', $body, $match, PREG_OFFSET_CAPTURE) === 1) {
                $start = $match[0][1];
                $body = substr($body, 0, $start).$section['html']."\n".substr($body, $start);
                $notes[] = 'added the "'.$section['heading'].'" section before "'.$section['before'].'"';
            } else {
                $notes[] = 'CHECK BY HAND: the "'.$section['before'].'" heading was not found, so the "'.$section['heading'].'" section was NOT added';
            }
        }

        foreach ($text['replace'] as [$old, $new]) {
            $short = mb_substr($new, 0, 40).'…';
            if (preg_match('~>\s*'.sisi_adsense_pages_pattern($new).'\s*<~u', $body) === 1) {
                $notes[] = "\"{$short}\" is already there";
            } elseif (preg_match('~(>\s*)'.sisi_adsense_pages_pattern($old).'(\s*<)~u', $body) === 1) {
                $body = (string) preg_replace_callback('~(>\s*)'.sisi_adsense_pages_pattern($old).'(\s*<)~u', fn (array $m): string => $m[1].$new.$m[2], $body, 1);
                $notes[] = "replaced the old text with \"{$short}\"";
            } else {
                $notes[] = 'CHECK BY HAND: "'.mb_substr($old, 0, 40).'…" was not found (edited in the panel?), so it was NOT replaced';
            }
        }

        return [$body, $notes];
    }

    /**
     * The inverse, for tests that need the text as it was before this update (exact, unreflowed text only).
     */
    function sisi_adsense_pages_undo(string $body, string $slug, string $locale): string
    {
        $text = sisi_adsense_pages_texts()[$slug][$locale];
        if (isset($text['section'])) {
            $body = str_replace($text['section']['html']."\n", '', $body);
        }
        foreach ($text['replace'] as [$old, $new]) {
            $body = str_replace('>'.$new.'<', '>'.$old.'<', $body);
        }

        return $body;
    }

    /**
     * Applies the changes to every stored language of the privacy and about pages. With $write false nothing is saved.
     *
     * @return array{0: list<string>, 1: bool} the report lines, and whether everything was found
     */
    function sisi_adsense_pages_run(bool $write): array
    {
        $lines = [];
        $complete = true;

        DB::transaction(function () use ($write, &$lines, &$complete): void {
            foreach (array_keys(sisi_adsense_pages_texts()) as $slug) {
                $page = Page::query()->where('slug', $slug)->with('translations')->first();
                if ($page === null) {
                    $lines[] = "CHECK BY HAND: there is no page with the slug \"{$slug}\". Nothing was changed on it.";
                    $complete = false;

                    continue;
                }

                foreach ($page->translations->sortBy(fn (PageTranslation $t): string => $t->locale->value) as $translation) {
                    $locale = $translation->locale->value;
                    $before = (string) $translation->getRawOriginal('body');
                    [$after, $notes] = sisi_adsense_pages_apply($before, $slug, $locale);

                    foreach ($notes as $note) {
                        $complete = $complete && ! str_starts_with($note, 'CHECK BY HAND');
                    }

                    if ($after === $before) {
                        $outcome = 'Nothing to change.';
                    } elseif ($write) {
                        // Through the model: the body mutator runs HtmlSanitizer, and saving clears the footer cache.
                        $translation->body = $after;
                        $translation->save();
                        $outcome = 'Saved.';
                    } else {
                        $outcome = 'Would save (dry run, nothing written).';
                    }

                    $lines[] = "{$slug} [{$locale}]: ".implode('; ', $notes).'. '.$outcome;
                }
            }
        });

        return [$lines, $complete];
    }
}

if (defined('SISI_ONE_OFF_LIBRARY_ONLY')) {
    return;
}

if (! is_file('vendor/autoload.php') || ! is_file('bootstrap/app.php')) {
    fwrite(STDERR, "Run this inside the application folder: ssh <host> 'cd ~/sisi.news && php' < deploy/one-off/2026-12-03-adsense-pages.php\n");
    exit(1);
}

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$write = in_array(getenv('DRY_RUN'), [false, '', '0'], true);
echo $write ? "Updating the privacy and about pages (write mode).\n" : "DRY RUN: reporting only, nothing is written.\n";

[$lines, $complete] = sisi_adsense_pages_run($write);
foreach ($lines as $line) {
    echo $line, "\n";
}

exit($complete ? 0 : 1);
