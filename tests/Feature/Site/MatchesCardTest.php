<?php

namespace Tests\Feature\Site;

use App\Enums\Locale;
use App\Services\MatchFeed;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Site\Services\MakesStories;
use Tests\TestCase;

/** The football card beside the home slider (owner, 2026-12-30): in the place of "top stories", fed by ESPN. */
class MatchesCardTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disableSiteCache();
        $this->travelTo(CarbonImmutable::parse('2027-01-09 14:00', 'Africa/Cairo'));
        // Pages never fetch anything: any outgoing request during a page fails the test.
        Http::preventStrayRequests();
    }

    /** One event as ESPN sends it; $at in Cairo time. */
    private function event(int $id, string $at, array $home, array $away, string $status = 'STATUS_SCHEDULED', string $state = 'pre', array $score = ['0', '0']): array
    {
        $side = fn (string $where, array $team, string $goals) => ['homeAway' => $where, 'score' => $goals, 'team' => ['id' => (string) $team[0], 'displayName' => $team[1]]];

        return [
            'id' => (string) $id,
            'date' => CarbonImmutable::parse($at, 'Africa/Cairo')->utc()->format('Y-m-d\TH:i\Z'),
            'status' => ['type' => ['name' => $status, 'state' => $state]],
            // ESPN lists the away side first in some answers.
            'competitions' => [['timeValid' => true, 'competitors' => [$side('away', $away, $score[1]), $side('home', $home, $score[0])]]],
        ];
    }

    /** @param  array<string, list<array>>  $byLeague */
    private function fakeEspn(array $byLeague): void
    {
        Http::fake(function ($request) use ($byLeague) {
            foreach ($byLeague as $league => $events) {
                if (str_contains($request->url(), "/{$league}/scoreboard")) {
                    return Http::response(['events' => $events]);
                }
            }

            return Http::response(['events' => []]);
        });
    }

    private function card(string $url = '/ar'): string
    {
        preg_match('/<section class="matches-card"(.*?)<\/section>/s', $this->get($url)->assertOk()->getContent(), $m);

        return preg_replace('/\s+/u', ' ', $m[1] ?? '');
    }

    private function manyStories(): void
    {
        foreach (range(1, 6) as $i) {
            $this->story(['title' => "Story {$i}", 'published_at' => now()->subMinutes($i)]);
        }
    }

    public function test_todays_matches_replace_the_top_stories_with_the_egyptian_side_first(): void
    {
        $this->manyStories();
        $this->fakeEspn([
            'eng.1' => [$this->event(1, '2027-01-09 14:30', [388, 'Coventry City'], [337, 'Brentford']), $this->event(2, '2027-01-09 19:30', [364, 'Liverpool'], [370, 'Fulham'])],
            'caf.champions' => [$this->event(3, '2027-01-09 21:00', [19223, 'Young Africans'], [8392, 'Zamalek'])],
        ]);
        $this->artisan('sisi:matches')->assertSuccessful();

        $card = $this->card();
        $this->assertStringContainsString('مباريات اليوم', $card);
        $this->assertMatchesRegularExpression('/يانغ أفريكانز.*الزمالك.*ليفربول.*فولهام.*كوفنتري سيتي.*برينتفورد/u', $card);
        $this->assertStringContainsString('9:00 م', $card);
        $this->assertStringContainsString('دوري أبطال أفريقيا', $card);
        $this->assertStringNotContainsString('matches-card__score', $card, 'no 0-0 before the kick-off');
        $this->get('/ar')->assertDontSee('hero-side__stories', false);

        $this->story(['title' => 'An English story'], locale: Locale::En);
        $this->assertMatchesRegularExpression('/Young Africans.*Zamalek/', $this->card('/en'));
    }

    public function test_without_matches_the_top_stories_stay(): void
    {
        $this->manyStories();

        $this->assertSame('', $this->card());
        $this->get('/ar')->assertSee('hero-side__stories', false);
    }

    public function test_a_day_without_matches_shows_the_next_day_that_has_one(): void
    {
        $this->story();
        $this->fakeEspn(['esp.1' => [
            $this->event(1, '2027-01-10 22:00', [83, 'Barcelona'], [86, 'Real Madrid']),
            $this->event(2, '2027-01-12 22:00', [94, 'Valencia'], [102, 'Villarreal']),
        ]]);
        $this->artisan('sisi:matches')->assertSuccessful();

        $card = $this->card();
        $this->assertStringContainsString('مباريات الغد', $card);
        $this->assertStringContainsString('برشلونة', $card);
        $this->assertStringNotContainsString('فالنسيا', $card);
    }

    public function test_live_scores_refresh_only_the_leagues_being_played_and_expire(): void
    {
        $this->story();
        $this->fakeEspn([
            'eng.1' => [$this->event(1, '2027-01-09 14:30', [359, 'Arsenal'], [363, 'Chelsea'])],
            'esp.1' => [$this->event(2, '2027-01-09 22:00', [83, 'Barcelona'], [94, 'Valencia'])],
        ]);
        $this->artisan('sisi:matches')->assertSuccessful();

        $requests = count(Http::recorded());
        $this->artisan('sisi:matches --live')->assertSuccessful();
        $this->assertCount($requests, Http::recorded(), 'nothing is being played: no request');

        $this->travelTo(CarbonImmutable::parse('2027-01-09 15:10', 'Africa/Cairo'));
        Http::swap(new Factory);
        $this->fakeEspn(['eng.1' => [$this->event(1, '2027-01-09 14:30', [359, 'Arsenal'], [363, 'Chelsea'], 'STATUS_FIRST_HALF', 'in', ['2', '1'])]]);
        $this->artisan('sisi:matches --live')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/eng.1/') && $r['dates'] === '20270109');
        $card = $this->card();
        $this->assertStringContainsString('مباشر', $card);
        $this->assertStringContainsString('<span>2</span><span aria-hidden="true">-</span><span>1</span>', $card);
        $this->assertStringContainsString('برشلونة', $card, 'the other league keeps its fixtures');

        $this->travelTo(CarbonImmutable::parse('2027-01-09 15:45', 'Africa/Cairo'));
        $card = $this->card();
        $this->assertStringNotContainsString('مباشر', $card, 'a score nobody refreshed is not live');
        $this->assertStringNotContainsString('<span>2</span>', $card);
    }

    public function test_finished_and_postponed_matches_and_unknown_teams(): void
    {
        $this->story();
        $this->fakeEspn(['caf.confed' => [
            $this->event(1, '2027-01-09 12:00', [10207, 'Al Ahly'], [999999, 'Brand <b>New</b> FC'], 'STATUS_FULL_TIME', 'post', ['3', '0']),
            $this->event(2, '2027-01-09 20:00', [8618, 'Raja'], [7517, 'USM Alger'], 'STATUS_POSTPONED', 'post'),
            $this->event(3, '2027-01-09 20:00', [8380, 'CS Sfaxien'], [20853, 'CR Belouizdad'], 'STATUS_CANCELED', 'post'),
        ]]);
        $this->artisan('sisi:matches')->assertSuccessful();

        $card = $this->card();
        $this->assertStringContainsString('انتهت', $card);
        $this->assertStringContainsString('<span>3</span>', $card);
        $this->assertStringContainsString('Brand &lt;b&gt;New&lt;/b&gt; FC', $card);
        $this->assertStringContainsString('تأجلت', $card);
        $this->assertSame(1, substr_count($card, 'matches-card__score'), 'a postponed match has no 0-0');
        $this->assertStringNotContainsString('الصفاقسي', $card, 'a cancelled match is left out');
    }

    public function test_only_egypts_friendlies_and_at_most_five_matches(): void
    {
        $this->story();
        $this->fakeEspn([
            'fifa.friendly' => [$this->event(50, '2027-01-09 18:00', [2917, 'Jordan'], [2620, 'Egypt']), $this->event(51, '2027-01-09 18:00', [205, 'Brazil'], [627, 'Japan'])],
            'ita.1' => array_map(fn ($i) => $this->event($i, '2027-01-09 21:45', [105, 'Atalanta'], [115, 'Parma']), range(1, 8)),
        ]);
        $this->artisan('sisi:matches')->assertSuccessful();

        $card = $this->card();
        $this->assertStringContainsString('الأردن', $card);
        $this->assertStringNotContainsString('البرازيل', $card);
        $this->assertSame(5, substr_count($card, '<li'));
    }

    public function test_a_failed_league_keeps_its_matches_until_they_are_a_day_old(): void
    {
        $this->story();
        $this->fakeEspn(['caf.champions' => [$this->event(1, '2027-01-11 21:00', [8392, 'Zamalek'], [7501, 'MC Alger'])]]);
        $this->artisan('sisi:matches')->assertSuccessful();

        Http::swap(new Factory);
        Http::fake(['*' => Http::response('Bad Request', 400)]);
        Log::spy();
        $this->artisan('sisi:matches')->assertFailed();
        Log::shouldHaveReceived('warning')->times(count(MatchFeed::LEAGUES));
        $this->assertStringContainsString('الزمالك', $this->card());

        $this->travel(25)->hours();
        $this->assertSame('', $this->card());
    }

    public function test_the_live_refresh_fetches_everything_when_nothing_is_stored(): void
    {
        $this->fakeEspn([]);
        Cache::forget(MatchFeed::CACHE_KEY);

        $this->artisan('sisi:matches --live')->assertSuccessful();

        Http::assertSentCount(count(MatchFeed::LEAGUES));
    }

    public function test_the_refreshes_are_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($event) => [$event->expression, $event->command]);

        $this->assertTrue($events->contains(fn ($e) => $e[0] === '47 */4 * * *' && str_ends_with($e[1], 'sisi:matches')));
        $this->assertTrue($events->contains(fn ($e) => $e[0] === '5-59/10 * * * *' && str_contains($e[1], 'sisi:matches --live')));
    }
}
