<?php

namespace Tests\Feature;

use App\Services\CarabaoCupService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CarabaoCupTest extends TestCase
{
    public function test_cup_uses_cached_schedule_and_empty_standings_for_each_prison(): void
    {
        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00', 'Europe/Oslo'));
        $participants = [1 => ['name' => 'Manchester City'], 2 => ['name' => 'Bradford']];
        $sequence = Http::fakeSequence()->push(['participants' => $participants, 'tournamentSeason' => ['name' => '2026/2027'], 'events' => [
                ['id' => 1, 'participantIds' => [1, 2], 'startDate' => '2026-12-15T20:00:00Z', 'status' => ['type' => 'notStarted'], 'tournament' => ['phaseType' => 'cup', 'phase' => 'playoff', 'stage' => 'quarterfinal']],
                ['id' => 2, 'participantIds' => [1, 2], 'startDate' => '2026-12-12T20:00:00Z', 'status' => ['type' => 'finished'], 'tournament' => ['phaseType' => 'cup', 'phase' => 'playoff', 'stage' => 'cupRound', 'round' => '4'], 'results' => [1 => ['runningScore' => 2], 2 => ['runningScore' => 1]]],
            ]])->push([], 503);
        Http::fake([
            '*/9140/schedule' => $sequence,
            '*/9140/standings' => Http::response(['participants' => $participants, 'standings' => []]),
            '*' => Http::response([], 404),
        ]);
        $service = app(CarabaoCupService::class);
        $this->assertSame(39, $service->tournamentId());
        $this->assertSame(9140, $service->seasonId());
        $this->assertTrue($service->refreshCompetitionData());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/9140/standings'));
        $this->assertTrue(config('services.schibsted_sports.competitions.carabao_cup.automatic_supported'));
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            $this->get('/'.$prison.'/carabao-cup')->assertOk()->assertSee('Carabao Cup')
                ->assertSee('Manchester City')->assertSee('Bradford')->assertSee('Kvartfinale')->assertSee('Runde 4')
                ->assertSee('/'.$prison.'/carabao-cup/utskrift', false)->assertDontSee('Tabell / ligafase');
            $this->get('/'.$prison.'/carabao-cup/utskrift')->assertOk()->assertSee('Sluttspill')
                ->assertSee('Kvartfinale')->assertSee('/'.$prison.'/carabao-cup', false)->assertDontSee('Ligafasetabell');
        }
        $this->assertFalse($service->refreshCompetitionData());
        $this->assertTrue($service->getCompetitionData()['usingStaleData']);
        $this->assertCount(2, $service->getCompetitionData()['matches']);
        Carbon::setTestNow();
    }
}
