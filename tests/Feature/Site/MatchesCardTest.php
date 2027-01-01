<?php

namespace Tests\Feature\Site;

use App\Enums\Locale;
use App\Services\MatchFeed;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Site\Services\MakesStories;
use Tests\TestCase;

/** The football card beside the home slider: Egyptian teams only (owner, 2027-01-01), from ESPN and TheSportsDB. */
class MatchesCardTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    private const AHLY = [138995, 'Al Ahly'];

    private const ZAMALEK = [138997, 'Zamalek'];

    private const SMOUHA = [139840, 'Smouha'];

    private const ENPPI = [139841, 'ENPPI'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->disableSiteCache();
        $this->travelTo(CarbonImmutable::parse('2027-01-09 14:00', 'Africa/Cairo'));
        // Pages never fetch anything: any outgoing request during a page fails the test.
        Http::preventStrayRequests();
    }

    /** One event as ESPN sends it; $at in Cairo time. */
    private function espn(int $id, string $at, array $home, array $away, string $status = 'STATUS_SCHEDULED', string $state = 'pre', array $score = ['0', '0']): array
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

    /** One event of the Egyptian league as TheSportsDB sends it; $at in Cairo time. */
    private function league(int $id, string $at, array $home, array $away, string $status = 'NS', array $score = [null, null]): array
    {
        return [
            'idEvent' => (string) $id,
            'strTimestamp' => CarbonImmutable::parse($at, 'Africa/Cairo')->utc()->format('Y-m-d\TH:i:s'),
            'intRound' => '14', 'strSeason' => '2026-2027', 'strStatus' => $status, 'strPostponed' => 'no',
            'idHomeTeam' => (string) $home[0], 'strHomeTeam' => $home[1], 'intHomeScore' => $score[0],
            'idAwayTeam' => (string) $away[0], 'strAwayTeam' => $away[1], 'intAwayScore' => $score[1],
        ];
    }

    /**
     * @param  list<array>  $round14
     * @param  array<string, list<array>>  $espn
     */
    private function fakeSources(array $round14 = [], array $espn = []): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($round14, $espn) {
            if (str_contains($request->url(), 'eventsnextleague.php')) {
                return Http::response(['events' => $round14 === [] ? null : [$round14[0]]]);
            }
            if (str_contains($request->url(), 'eventsround.php')) {
                return Http::response(['events' => $request['r'] == 14 ? $round14 : null]);
            }
            foreach ($espn as $league => $events) {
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

    public function test_the_next_matches_of_egyptian_teams_replace_the_top_stories(): void
    {
        foreach (range(1, 6) as $i) {
            $this->story(['title' => "Story {$i}", 'published_at' => now()->subMinutes($i)]);
        }
        $this->fakeSources(
            [$this->league(1, '2027-01-10 17:00', self::SMOUHA, self::ENPPI), $this->league(2, '2027-01-10 17:00', self::AHLY, self::SMOUHA)],
            [
                'caf.champions' => [
                    $this->espn(3, '2027-01-09 21:00', [19223, 'Young Africans'], [8392, 'Zamalek']),
                    $this->espn(4, '2027-01-09 18:00', [7501, 'MC Alger'], [18816, 'Club Africain']),
                ],
                'caf.nations_qual' => [$this->espn(5, '2027-01-13 20:00', [2620, 'Egypt'], [14075, 'South Sudan'])],
            ],
        );
        $this->artisan('sisi:matches')->assertSuccessful();

        $card = $this->card();
        $this->assertStringContainsString('مباريات الفرق المصرية', $card);
        $this->assertMatchesRegularExpression('/أبطال أفريقيا · اليوم.*يانغ أفريكانز.*9:00 م.*الزمالك.*الدوري المصري · غدًا.*الأهلي.*سموحة.*سموحة.*إنبي.*الأربعاء 13 يناير.*مصر.*جنوب السودان/u', $card);
        $this->assertStringNotContainsString('مولودية', $card, 'no Egyptian side');
        $this->assertStringNotContainsString('matches-card__score', $card, 'no 0-0 before the kick-off');
        $this->get('/ar')->assertDontSee('hero-side__stories', false);

        $this->story(['title' => 'An English story'], locale: Locale::En);
        $this->assertMatchesRegularExpression('/Young Africans.*Zamalek.*Egyptian Premier League · Tomorrow.*Al Ahly/', $this->card('/en'));
    }

    public function test_without_matches_the_top_stories_stay(): void
    {
        foreach (range(1, 3) as $i) {
            $this->story(['title' => "Story {$i}", 'published_at' => now()->subMinutes($i)]);
        }
        $this->fakeSources();
        $this->artisan('sisi:matches')->assertSuccessful();

        $this->assertSame('', $this->card());
        $this->get('/ar')->assertSee('hero-side__stories', false);
    }

    public function test_live_scores_refresh_only_what_is_being_played_and_expire(): void
    {
        $this->story();
        $espn = ['caf.confed' => [$this->espn(9, '2027-01-09 22:00', [8618, 'Raja'], [10207, 'Al Ahly'])]];
        $this->fakeSources([$this->league(1, '2027-01-09 14:30', self::ZAMALEK, self::ENPPI)], $espn);
        $this->artisan('sisi:matches')->assertSuccessful();

        $requests = count(Http::recorded());
        $this->artisan('sisi:matches --live')->assertSuccessful();
        $this->assertCount($requests, Http::recorded(), 'nothing is being played: no request');

        $this->travelTo(CarbonImmutable::parse('2027-01-09 15:10', 'Africa/Cairo'));
        $this->fakeSources([$this->league(1, '2027-01-09 14:30', self::ZAMALEK, self::ENPPI, '1H', ['2', '1'])], $espn);
        $this->artisan('sisi:matches --live')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'eventsround.php') && $r['r'] == 14 && $r['s'] === '2026-2027');
        $card = $this->card();
        $this->assertStringContainsString('matches-card__live', $card);
        $this->assertStringContainsString('<span>2</span><span aria-hidden="true">-</span><span>1</span>', $card);
        $this->assertStringContainsString('الرجاء البيضاوي', $card, 'the other league keeps its fixtures');

        $this->travelTo(CarbonImmutable::parse('2027-01-09 15:45', 'Africa/Cairo'));
        $card = $this->card();
        $this->assertStringNotContainsString('matches-card__live', $card, 'a score nobody refreshed is not live');
        $this->assertStringNotContainsString('<span>2</span>', $card);

        $this->travelTo(CarbonImmutable::parse('2027-01-09 22:30', 'Africa/Cairo'));
        $this->fakeSources([], ['caf.confed' => [$this->espn(9, '2027-01-09 22:00', [8618, 'Raja'], [10207, 'Al Ahly'], 'STATUS_FIRST_HALF', 'in', ['0', '1'])]]);
        $this->artisan('sisi:matches --live')->assertSuccessful();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/caf.confed/') && $r['dates'] === '20270109');
        $this->assertStringContainsString('<span>0</span><span aria-hidden="true">-</span><span>1</span>', $this->card());
    }

    public function test_finished_postponed_cancelled_and_unknown_teams(): void
    {
        $this->story();
        $this->fakeSources([
            $this->league(1, '2027-01-09 12:00', self::AHLY, [999999, 'Brand <b>New</b> FC'], 'FT', ['3', '0']),
            $this->league(2, '2027-01-09 20:00', self::ZAMALEK, self::SMOUHA, 'PST'),
            $this->league(3, '2027-01-09 20:00', self::ENPPI, [139844, 'Al Masry'], 'CANC'),
            $this->league(4, '2027-01-08 20:00', self::ENPPI, [139845, 'El Gouna'], 'FT', ['1', '1']),
            $this->league(5, '2027-01-11 20:00', [139850, 'Wadi Degla'], [139852, 'ZED'], 'PST'),
        ]);
        $this->artisan('sisi:matches')->assertSuccessful();

        $card = $this->card();
        $this->assertSame(2, substr_count($card, '<li'), 'not the cancelled one, yesterday’s, or one put off from a later day');
        $this->assertStringContainsString('انتهت', $card);
        $this->assertStringContainsString('<span>3</span>', $card);
        $this->assertStringContainsString('Brand &lt;b&gt;New&lt;/b&gt; FC', $card);
        $this->assertStringContainsString('تأجلت', $card);
        $this->assertSame(1, substr_count($card, 'matches-card__score'));
    }

    public function test_at_most_five_matches(): void
    {
        $this->story();
        $this->fakeSources(array_map(fn ($i) => $this->league($i, '2027-01-12 20:00', self::ENPPI, self::SMOUHA), range(1, 9)));
        $this->artisan('sisi:matches')->assertSuccessful();

        $this->assertSame(5, substr_count($this->card(), '<li'));
    }

    public function test_a_failed_source_keeps_its_matches_until_they_are_a_day_old(): void
    {
        $this->story();
        $this->fakeSources([$this->league(1, '2027-01-11 21:00', self::ZAMALEK, self::AHLY)]);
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
        $this->fakeSources([$this->league(1, '2027-01-11 21:00', self::ZAMALEK, self::AHLY)]);

        $this->artisan('sisi:matches --live')->assertSuccessful();

        // The league: its next match and three rounds. ESPN: January and February (35 days) for each competition.
        Http::assertSentCount(4 + 2 * (count(MatchFeed::LEAGUES) - 1));
    }

    public function test_the_refreshes_are_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($event) => [$event->expression, $event->command]);

        $this->assertTrue($events->contains(fn ($e) => $e[0] === '47 */4 * * *' && str_ends_with($e[1], 'sisi:matches')));
        $this->assertTrue($events->contains(fn ($e) => $e[0] === '5-59/10 * * * *' && str_contains($e[1], 'sisi:matches --live')));
    }
}
