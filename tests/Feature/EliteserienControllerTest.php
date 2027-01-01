<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EliteserienControllerTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-07-01 12:00:00', 'Europe/Oslo'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @test */
    public function public_page_responds_with_eliteserien_data(): void
    {
        Cache::flush();

        Http::fake([
            '*/tournaments/seasons/8766/schedule' => Http::response($this->schedulePayload(), 200),
            '*/tournaments/seasons/8766/standings' => Http::response($this->standingsPayload(), 200),
            'tvguide.vg.no/*' => Http::response([[
                'channel' => ['name' => 'TV 2 Sport 1', 'slug' => 'tv2-sport-1'],
                'listings' => [[
                    'title' => ['type' => 'sportsTitle', 'slug' => 'eliteserien', 'title' => 'Eliteserien'],
                    'sportsEvent' => ['id' => 1, 'name' => 'Hjemmelag - Bortelag'],
                    'startsAt' => '2026-07-01T18:00:00Z',
                    'isLive' => true,
                    'isRerun' => false,
                ]],
            ]], 200),
        ]);

        $this->warmCompetition(8766);
        $this->warmTv(now('Europe/Oslo'), 1);

        $response = $this->get('/eliteserien');

        $response->assertOk();
        $response->assertSee('Eliteserien 2026');
        $response->assertSee('Tabell');
        $response->assertSee('Eliteserien på TV');
        $response->assertSee('Kanalutvalg: Ringerike fengsel');
        $response->assertSee('Hjemmelag – Bortelag');
        $response->assertSee('Kommende kamper');
        $response->assertSee('Siste resultater');
        $response->assertSee('Kilde: Schibsted/VG SportsNext-data.');
        $response->assertSee('Trykk på lagnavnet for å se hele sesongens kamper');
        $response->assertDontSee('Beta');
    }

    /** @test */
    public function test_diagnostic_route_is_unavailable_outside_local_environment(): void
    {
        $this->get('/eliteserien/test')->assertNotFound();
    }

    /** @test */
    public function test_diagnostic_route_stays_unavailable_when_external_data_fails(): void
    {
        Http::fake(['*' => Http::response([], 500)]);

        $this->get('/eliteserien/test')->assertNotFound();
    }

    /** @test */
    public function sport_page_contains_eliteserien_button(): void
    {
        $response = $this->get('/ringerike/sport');

        $response->assertOk();
        $response->assertSee('Eliteserien');
        $response->assertDontSee('Sesong-ID:');
        $response->assertSee('/eliteserien');
    }

    /** @test */
    public function catalog_file_contains_verified_eliteserien_counts(): void
    {
        $catalog = json_decode(File::get(storage_path('app/reference/schibsted-football-tournaments.json')), true);
        $eliteserien = collect($catalog['tournaments'])->firstWhere('name', 'Eliteserien');

        $this->assertSame(38, $eliteserien['tournament_id']);
        $this->assertSame(8766, $eliteserien['current_season_id']);
        $this->assertSame(240, $eliteserien['observed_response']['schedule_event_count']);
        $this->assertSame(16, $eliteserien['observed_response']['standings_team_count']);
        $this->assertSame(19, $eliteserien['observed_response']['tournament_season_count']);
    }

    private function schedulePayload(): array
    {
        $participants = [];

        for ($i = 1; $i <= 16; $i++) {
            $participants[$i] = ['name' => 'Eliteserien Team '.$i];
        }

        $events = [];

        for ($i = 1; $i <= 240; $i++) {
            $homeId = (($i - 1) % 16) + 1;
            $awayId = ($i % 16) + 1;
            $finished = $i <= 120;

            $events[] = [
                'id' => $i,
                'startDate' => $finished ? '2026-06-01T12:00:00Z' : '2099-08-01T12:00:00Z',
                'participantIds' => [$homeId, $awayId],
                'status' => ['type' => $finished ? 'finished' : 'notstarted'],
                'results' => [
                    $homeId => ['runningScore' => 1],
                    $awayId => ['runningScore' => 0],
                ],
            ];
        }

        return [
            'updatedAt' => '2026-07-14T10:00:00Z',
            'events' => $events,
            'participants' => $participants,
            'tournament' => ['id' => 38, 'name' => 'Eliteserien'],
            'tournamentSeason' => ['id' => 8766, 'name' => 'Eliteserien 2026'],
            'countries' => [],
        ];
    }

    private function standingsPayload(): array
    {
        $participants = [];
        $teamStandings = [];

        for ($i = 1; $i <= 16; $i++) {
            $participants[$i] = ['name' => 'Eliteserien Team '.$i];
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
                ['groupName' => 'Eliteserien', 'teamStandings' => $teamStandings],
            ],
            'tournament' => ['id' => 38, 'name' => 'Eliteserien'],
            'tournamentSeason' => ['id' => 8766, 'name' => 'Eliteserien 2026'],
            'participants' => $participants,
            'countries' => [],
        ];
    }
}
