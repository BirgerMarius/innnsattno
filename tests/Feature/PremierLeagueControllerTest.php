<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PremierLeagueControllerTest extends TestCase
{
    public function test_unresolved_live_broadcast_candidates_and_replay_selection_are_kept_on_print(): void
    {
        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-12-09 12:00:00', 'Europe/Oslo'));
        $live = ['id' => 700, 'title' => ['type' => 'sportsTitle', 'title' => 'Premier League'], 'startsAt' => '2026-12-14T19:55:00Z', 'isLive' => true, 'isRerun' => false];
        $replay = ['id' => 701, 'title' => ['type' => 'sportsTitle', 'title' => 'Premier League'], 'sportsEvent' => ['name' => 'Replay Home - Replay Away'], 'startsAt' => '2026-12-15T19:00:00Z', 'isLive' => false, 'isRerun' => true];
        Http::fake(['tvguide.vg.no/*' => Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => [$live, $replay]]]), '*' => Http::response([], 404)]);
        $this->warmTv(now('Europe/Oslo'), 14, 'ilseng');

        $service = app(\App\Services\PremierLeagueService::class);
        $base = $service->normalizeCompetitionData(['events' => [], 'participants' => []], []);
        $fixtures = [
            ['homeTeam' => 'Hull City', 'awayTeam' => 'Tottenham', 'homeEmblemUrl' => null, 'awayEmblemUrl' => null, 'startsAt' => Carbon::parse('2026-12-14 21:00', 'Europe/Oslo'), 'isFinished' => false],
            ['homeTeam' => 'Andre', 'awayTeam' => 'Lag', 'homeEmblemUrl' => null, 'awayEmblemUrl' => null, 'startsAt' => Carbon::parse('2026-12-14 21:30', 'Europe/Oslo'), 'isFinished' => false],
        ];
        $data = $base;
        $mock = \Mockery::mock(\App\Services\PremierLeagueService::class)->makePartial();
        $mock->shouldReceive('getCompetitionData')->andReturnUsing(function () use (&$data) { return $data; });
        $this->app->instance(\App\Services\PremierLeagueService::class, $mock);
        foreach ([0, 1, 2] as $count) {
            $data = $base;
            $data['matches'] = array_slice($fixtures, 0, $count);

            $page = $this->get('/ilseng/premier-league')->assertOk()->assertSee('Kamp ikke bekreftet')
                ->assertSee('Sendestart 20.55')->assertSee('TV3+')->assertDontSee('Replay Home')
                ->assertSee('class="football-broadcast-choices"', false)
                ->assertSee('class="active" href="?visning=direkte"  aria-current="page"', false);
            $this->assertCount($count, $page->viewData('tv3Plus')['unresolved'][0]['candidates']);
            if ($count === 1) $page->assertSee('TV3+ viser sannsynligvis Hull City – Tottenham')->assertSee('Avspark 21.00')->assertDontSee('Mulige kamper:');
            elseif ($count === 2) $page->assertSee('Mulige kamper:')->assertSee('Hull City')->assertSee('Avspark 21.00');
            else $page->assertDontSee('Mulige kamper:')->assertDontSee('viser sannsynligvis');

            $this->get('/ilseng/premier-league?visning=repriser')->assertOk()
                ->assertSee('Replay Home')->assertSee('Reprise')
                ->assertSee('class="active" href="?visning=repriser"  aria-current="page"', false)
                ->assertSee('/ilseng/premier-league/utskrift?visning=repriser', false);
            $print = $this->get('/ilseng/premier-league/utskrift?visning=repriser')->assertOk()
                ->assertSee('Kamp ikke bekreftet')->assertSee('Sendestart 20.55')->assertSee('Replay Home')->assertSee('Reprise');
            $this->assertCount($count, $print->viewData('tv3Plus')['unresolved'][0]['candidates']);
            if ($count === 1) $print->assertSee('TV3+ viser sannsynligvis Hull City – Tottenham')->assertSee('Avspark 21.00');
            if ($count === 2) $print->assertSee('Mulige kamper:');
            if ($count === 0) $print->assertDontSee('viser sannsynligvis')->assertDontSee('Mulige kamper:');
            $this->get('/ilseng/premier-league/utskrift')->assertOk()->assertDontSee('Replay Home');
        }
        Carbon::setTestNow();
    }

    /** @test */
    public function test_diagnostic_route_is_unavailable_outside_local_environment(): void
    {
        $this->get('/premier-league/test')->assertNotFound();
    }

    /** @test */
    public function screen_page_shows_all_cached_tv_matches_between_the_hero_and_table(): void
    {
        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-09-10 10:00:00', 'Europe/Oslo'));
        $listings = array_map(fn (int $number) => [
            'title' => ['type' => 'sportsTitle', 'slug' => 'premier-league', 'title' => 'Premier League'],
            'sportsEvent' => ['id' => $number, 'name' => 'Hjemmelag '.$number.' - Bortelag '.$number],
            'startsAt' => sprintf('2026-09-10T%02d:55:00Z', 17 + $number),
            'isLive' => true,
            'isRerun' => false,
        ], range(1, 4));

        Http::fake([
            '*/tournaments/seasons/9186/schedule' => Http::response($this->schedulePayload(), 200),
            '*/tournaments/seasons/9186/standings' => Http::response($this->standingsPayload(), 200),
            'tvguide.vg.no/*' => Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => $listings]], 200),
        ]);

        $this->warmCompetition(9186);
        $this->warmTv(now('Europe/Oslo'), 7);

        $response = $this->get('/premier-league')->assertOk()
            ->assertSeeInOrder(['Premier League på TV', 'Tabell'])
            ->assertSee('Hjemmelag 1 – Bortelag 1')
            ->assertSee('Hjemmelag 3 – Bortelag 3')
            ->assertSee('Hjemmelag 4 – Bortelag 4')
            ->assertSee('Sendestart 20.55')
            ->assertSee('TV3+')
            ->assertSee('Kanalutvalg: Ringerike fengsel')
            ->assertSee('.pl-tv3-plus-match { align-items: flex-start; flex-direction: column;', false);

        $this->assertSame(4, substr_count($response->getContent(), '<article class="pl-tv3-plus-match">'));
        Carbon::setTestNow();
    }

    /** @test */
    public function ilseng_url_uses_its_own_tv_cache_and_ignores_a_conflicting_query_parameter(): void
    {
        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-09-10 10:00:00', 'Europe/Oslo'));
        $listing = [[
            'title' => ['type' => 'sportsTitle', 'title' => 'Premier League'],
            'sportsEvent' => ['id' => 99, 'name' => 'Bare Ringerike - Ikke Ilseng'],
            'startsAt' => '2026-09-10T18:00:00Z', 'isLive' => true, 'isRerun' => false,
        ]];
        Http::fake(function ($request) use ($listing) {
            if (str_contains($request->url(), 'tvguide.vg.no')) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
                return Http::response([['channel' => ['name' => 'Viasat Explore'], 'listings' => str_contains($query['channels'] ?? '', 'viasat-explore') ? $listing : []]]);
            }
            return Http::response([], 200);
        });
        $this->warmTv(now('Europe/Oslo'), 7, 'ringerike');
        $this->warmTv(now('Europe/Oslo'), 7, 'ilseng');

        $this->get('/ringerike/premier-league')->assertOk()->assertSee('Bare Ringerike – Ikke Ilseng')->assertSee('Kanalutvalg: Ringerike fengsel');
        $this->get('/ilseng/premier-league?fengsel=ringerike')->assertOk()
            ->assertDontSee('Bare Ringerike – Ikke Ilseng')
            ->assertSee('Kanalutvalg: Ilseng fengsel');
        Carbon::setTestNow();
    }

    private function schedulePayload(): array
    {
        $participants = [];

        for ($i = 1; $i <= 20; $i++) {
            $participants[$i] = ['name' => 'Team '.$i];
        }

        $events = [];

        for ($i = 1; $i <= 380; $i++) {
            $homeId = (($i - 1) % 20) + 1;
            $awayId = ($i % 20) + 1;
            $finished = $i <= 190;

            $events[] = [
                'id' => $i,
                'startDate' => $finished ? '2026-05-01T12:00:00Z' : '2099-08-01T12:00:00Z',
                'participantIds' => [$homeId, $awayId],
                'status' => ['type' => $finished ? 'finished' : 'notstarted'],
                'results' => [
                    $homeId => ['runningScore' => 1],
                    $awayId => ['runningScore' => 0],
                ],
            ];
        }

        return [
            'events' => $events,
            'participants' => $participants,
            'tournament' => ['id' => 3, 'name' => 'Premier League'],
            'tournamentSeason' => ['id' => 9186, 'name' => '2026/27'],
            'countries' => [],
        ];
    }

    private function standingsPayload(): array
    {
        $participants = [];
        $teamStandings = [];

        for ($i = 1; $i <= 20; $i++) {
            $participants[$i] = ['name' => 'Team '.$i];
            $teamStandings[] = [
                'teamId' => $i,
                'rank' => $i,
                'played' => 0,
                'wins' => 0,
                'draws' => 0,
                'losses' => 0,
                'goalsFor' => 0,
                'goalsAgainst' => 0,
                'points' => 0,
            ];
        }

        return [
            'standings' => [
                ['groupName' => 'Premier League', 'teamStandings' => $teamStandings],
            ],
            'tournament' => ['id' => 3, 'name' => 'Premier League'],
            'tournamentSeason' => ['id' => 9186, 'name' => '2026/27'],
            'participants' => $participants,
            'countries' => [],
        ];
    }
}
