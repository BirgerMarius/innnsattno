<?php

namespace Tests\Feature;

use App\Services\PremierLeagueService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FootballLiveMatchesTest extends TestCase
{
    public function test_match_moves_from_upcoming_to_live_to_result(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 20:00', 'Europe/Oslo'));
        Cache::flush();
        $service = app(PremierLeagueService::class);
        $event = ['id' => 1, 'startDate' => '2026-12-15T19:30:00Z', 'participantIds' => [1, 2], 'status' => ['type' => 'notStarted'], 'results' => [1 => ['runningScore' => 2], 2 => ['runningScore' => 1]]];
        foreach (['notStarted', 'inProgress', 'finished'] as $state) {
            $event['status']['type'] = $state;
            $data = $service->normalizeCompetitionData(['events' => [$event], 'participants' => [1 => ['name' => 'A'], 2 => ['name' => 'B']]], []);
            $this->assertCount($state === 'notStarted' ? 1 : 0, $data['upcomingFixtures']);
            $this->assertCount($state === 'inProgress' ? 1 : 0, $data['liveMatches']);
            $this->assertCount($state === 'finished' ? 1 : 0, $data['recentResults']);
            $this->assertSame($state === 'notStarted' ? null : 2, $data['matches'][0]['homeScore']);
        }
    }

    public function test_all_competition_pages_and_prints_show_live_matches(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 00:10', 'Europe/Oslo'));
        Cache::flush();
        Http::fake();
        $competitions = [
            ['PremierLeagueService', 'premier_league', 9186, 'premier-league', 'utskrift'],
            ['EliteserienService', 'eliteserien', 8766, 'eliteserien', 'utskrift'],
            ['ObosLigaenService', 'obos_ligaen', 8767, 'obos-ligaen', 'utskrift'],
            ['LaLigaService', 'la_liga', 9227, 'la-liga', 'utskrift'],
            ['BundesligaService', 'bundesliga', 9237, 'bundesliga', 'utskrift'],
            ['ChampionsLeagueService', 'champions_league', 9168, 'champions-league', 'print'],
            ['EuropaLeagueService', 'europa_league', 9170, 'europa-league', 'print'],
            ['ConferenceLeagueService', 'conference_league', 9171, 'conference-league', 'print'],
            ['NationsLeagueService', 'nations_league', 8889, 'nations-league', 'utskrift'],
            ['CarabaoCupService', 'carabao_cup', 9140, 'carabao-cup', 'utskrift'],
        ];
        foreach ($competitions as [$class, $key, $season, $path, $print]) {
            $service = app('App\\Services\\'.$class);
            $data = $service->normalizeCompetitionData(['participants' => [1 => ['name' => 'Lag A'], 2 => ['name' => 'Lag B']], 'events' => [[
                'id' => 1, 'startDate' => '2026-12-15T22:30:00Z', 'participantIds' => [1, 2], 'status' => ['type' => 'inProgress'],
                'results' => [1 => ['runningScore' => 2], 2 => ['runningScore' => 1]],
                'tournament' => ['phaseType' => 'group', 'phase' => 'group'],
            ]]], []);
            $data['sourceFetchedAt'] = now()->toIso8601String();
            $data['lastUpdated'] = now('Europe/Oslo');
            Cache::forever('schibsted_sports.'.$key.'.'.$season.'.last_good', $data);
            $this->get('/ringerike/'.$path)->assertOk()->assertSee('Pågående kamper')->assertSee('2–1');
            $this->get('/ringerike/'.$path.'/'.$print)->assertOk()->assertSee('Pågående kamper')->assertSee('2–1');
        }
        Http::assertNothingSent();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_live_scores_statuses_and_prints_use_cached_data_across_midnight(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 00:10', 'Europe/Oslo'));
        Cache::flush();
        Http::fake();
        $participants = [1 => ['name' => 'Hjemme'], 2 => ['name' => 'Borte']];
        $events = [];
        foreach (['inProgress', 'live', 'notStarted', 'finished', 'abandoned', 'postponed', 'cancelled'] as $i => $status) {
            $events[] = ['id' => $i + 1, 'startDate' => $i === 0 ? '2026-12-15T22:30:00Z' : '2026-12-16T19:00:00Z', 'participantIds' => [1, 2], 'status' => ['type' => $status], 'results' => $i === 1 ? [] : [1 => ['runningScore' => 0], 2 => ['runningScore' => 0]]];
        }
        $service = app(PremierLeagueService::class);
        $data = $service->normalizeCompetitionData(['events' => $events, 'participants' => $participants], []);
        $data['sourceFetchedAt'] = now()->toIso8601String();
        $data['lastUpdated'] = now('Europe/Oslo');
        Cache::forever('schibsted_sports.premier_league.9186.last_good', $data);
        $data = $service->getCompetitionData();
        $this->assertCount(2, $data['liveMatches']);
        $this->assertSame(0, $data['liveMatches'][0]['homeScore']);
        $this->assertNull($data['liveMatches'][1]['homeScore']);
        $this->assertFalse($data['liveMatches'][0]['isFinished']);
        $this->assertCount(1, $data['recentResults']);
        $this->assertCount(1, $data['upcomingFixtures']);
        $this->assertSame(['Avbrutt', 'Utsatt', 'Avlyst'], array_column($data['otherMatches'], 'statusLabel'));
        $this->get('/ringerike/premier-league')->assertOk()->assertSee('Pågående kamper')->assertSee('Pågår')->assertSee('0–0')->assertSee('Avbrutt')->assertSee('Utsatt')->assertSee('Avlyst');
        $this->get('/ringerike/premier-league/utskrift')->assertOk()->assertSee('Pågående kamper')->assertSee('Pågår')->assertSee('0–0')->assertSee('Sist oppdatert');
        $this->get('/ringerike/premier-league/lag/1')->assertOk()->assertSee('Pågår')->assertSee('0–0');
        $this->get('/ringerike/premier-league/lag/1/utskrift')->assertOk()->assertSee('Pågår')->assertSee('0–0')->assertSee('Sist oppdatert');
        Http::assertNothingSent();
    }
}
