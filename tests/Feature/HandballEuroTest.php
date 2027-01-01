<?php

namespace Tests\Feature;

use App\Services\ExternalDataFailureNotifier;
use App\Services\HandballEuroService;
use App\Services\TvGuideService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class HandballEuroTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-12-05 12:00', 'Europe/Oslo'));
        $notifier = Mockery::mock(ExternalDataFailureNotifier::class)->shouldIgnoreMissing();
        $this->app->instance(ExternalDataFailureNotifier::class, $notifier);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function schedule(bool $resolved = false): array
    {
        $participants = [
            '1' => ['name' => 'Norge', 'isVirtual' => false],
            '2' => ['name' => 'Sveits', 'isVirtual' => false],
            '3' => ['name' => 'Taper SF 1', 'isVirtual' => ! $resolved],
            '4' => ['name' => 'Sverige', 'isVirtual' => false],
            '5' => ['name' => 'Nord-Makedonia', 'isVirtual' => false],
        ];
        if ($resolved) $participants['3'] = ['name' => 'Danmark', 'isVirtual' => false];
        return ['tournament' => ['id' => 114], 'tournamentSeason' => ['id' => 9041], 'participants' => $participants, 'events' => [
            ['id' => 1, 'startDate' => '2026-12-06T19:00:00Z', 'participantIds' => ['1', '2'], 'status' => ['type' => $resolved ? 'finished' : 'notStarted'], 'results' => ['1' => ['runningScore' => 30], '2' => ['runningScore' => 22]], 'tournament' => ['stageName' => 'Gruppe B']],
            ['id' => 3, 'startDate' => '2026-12-08T19:00:00Z', 'participantIds' => ['5', '1'], 'status' => ['type' => 'notStarted'], 'tournament' => ['stageName' => 'Gruppe B']],
            ['id' => 2, 'startDate' => '2026-12-18T16:45:00Z', 'participantIds' => ['3', '4'], 'status' => ['type' => 'notStarted'], 'tournament' => ['phaseType' => 'cup', 'stage' => 'semifinal']],
        ]];
    }

    private function standings(): array
    {
        return ['tournament' => ['id' => 114], 'tournamentSeason' => ['id' => 9041], 'participants' => ['1' => ['name' => 'Norge']], 'standings' => [['groupName' => 'B', 'stageName' => 'Gruppe B', 'teamStandings' => [['teamId' => '1', 'rank' => 1, 'played' => 1, 'goalsFor' => 26, 'goalsAgainst' => 24, 'points' => 2]]]]];
    }

    private function fakeTv(): void
    {
        $listing = ['title' => ['title' => 'Håndball-EM, kvinner'], 'sportsEvent' => ['name' => 'Norge - Sveits'], 'startsAt' => '2026-12-06T18:50:00Z', 'isLive' => true, 'isRerun' => false];
        $replay = $listing; $replay['isRerun'] = true;
        $studio = $listing; $studio['title']['title'] = 'Håndball-EM: Studio kvinner';
        $unknown = $listing; $unknown['isLive'] = false;
        $next = $listing; $next['sportsEvent']['name'] = 'Nord-Makedonia - Norge'; $next['startsAt'] = '2026-12-08T18:50:00Z';
        $tv = Mockery::mock(TvGuideService::class);
        $tv->shouldReceive('getSchedule')->andReturn([
            ['channel' => ['slug' => 'tv2-direkte', 'name' => 'TV 2 Direkte'], 'listings' => [$listing, $replay, $studio, $unknown]],
            ['channel' => ['slug' => 'v-sport-1', 'name' => 'V Sport 1'], 'listings' => [$listing]],
            ['channel' => ['slug' => 'tv3', 'name' => 'TV3'], 'listings' => [$replay, $studio, $unknown, $next]],
            ['channel' => ['slug' => 'stream', 'name' => 'Strømming'], 'listings' => [$listing]],
        ]);
        $this->app->instance(TvGuideService::class, $tv);
    }

    private function refreshData(bool $resolved = false): void
    {
        Http::fake(['*/schedule' => Http::response($this->schedule($resolved)), '*/standings' => Http::response($this->standings())]);
        $service = app(HandballEuroService::class);
        $this->assertTrue($service->refresh('schedule'));
        $this->assertTrue($service->refresh('standings'));
    }

    public function test_every_prison_sport_page_links_to_its_own_euro_page(): void
    {
        Http::fake();
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            $this->get('/'.$prison.'/sport')->assertOk()->assertSee('href="'.route('prison.handball-euro', $prison, false).'"', false);
        }
    }

    public function test_pages_and_prints_keep_prison_and_filter_confirmed_direct_tv(): void
    {
        $this->refreshData();
        $this->fakeTv();
        $requests = Http::recorded()->count();
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            $response = $this->get('/'.$prison.'/handball-em')->assertOk()->assertSee('Norges neste kamp')->assertSee('06.12. 20.00')->assertSee('Lag ikke avklart')->assertSee('Gruppe B')->assertSee('/'.$prison.'/handball-em/kamper-pa-tv/utskrift')->assertSee('/'.$prison.'/handball-em/program-og-tabeller/utskrift');
            $response->assertSee('TV 2 Direkte')->assertSee('sending 19.50')->assertSee('Nord-Makedonia')->assertDontSee('kanallisten');
            $this->get('/'.$prison.'/handball-em?uke=neste')->assertOk()->assertSee('Sveits')->assertSee('Nord-Makedonia')->assertSee('aria-current="page"', false);
            $poster = $this->get('/'.$prison.'/handball-em/kamper-pa-tv/utskrift?uke=denne')->assertOk()->assertSee('/'.$prison.'/handball-em?uke=denne')->assertSee('UKAS KAMPER')->assertSee('Sveits')->assertSee('TV 2 Direkte')->assertDontSee('Nord-Makedonia')->assertDontSee('TV3')->assertDontSee('Strømming');
            $nextPoster = $this->get('/'.$prison.'/handball-em/kamper-pa-tv/utskrift?uke=neste')->assertOk()->assertSee('/'.$prison.'/handball-em?uke=neste')->assertDontSee('Sveits');
            if ($prison === 'kongsvinger') $nextPoster->assertDontSee('Nord-Makedonia')->assertDontSee('TV3');
            else $nextPoster->assertSee('Nord-Makedonia')->assertSee('TV3');
            $this->get('/'.$prison.'/handball-em/program-og-tabeller/utskrift')->assertOk()->assertSee('/'.$prison.'/handball-em')->assertSee('Tabeller')->assertSee('Lag ikke avklart');
        }
        $this->assertCount($requests, Http::recorded());
    }

    public function test_missing_channel_notice_only_when_list_is_empty(): void
    {
        $this->refreshData();
        $this->fakeTv();
        config(['prisons.all.kongsvinger.tv_channels' => []]);
        foreach (['handball-em', 'handball-em/kamper-pa-tv/utskrift', 'handball-em/program-og-tabeller/utskrift'] as $path) {
            $this->assertStringContainsStringIgnoringCase('kanallisten', $this->get('/kongsvinger/'.$path)->assertOk()->assertDontSee('TV 2 Direkte')->getContent());
        }
    }

    public function test_playoff_rounds_use_specific_stage_and_are_shown_in_pages_and_program_prints(): void
    {
        $schedule = $this->schedule(true);
        $schedule['events'] = [];
        $rounds = [
            ['5thPlaceFinal', 'Placement Match for 5th', 'Kamp om 5. plass'],
            ['quarterfinal', 'Quarterfinal', 'Kvartfinale'],
            ['semifinal', 'Knockout Stage', 'Semifinale'],
            ['3rdPlaceFinal', 'Knockout Stage', 'Bronsefinale'],
            ['final', 'Knockout Stage', 'Finale'],
            ['unknown', 'Knockout Stage', 'Sluttspill'],
            [null, 'Third Place Match', 'Bronsefinale'],
        ];
        foreach ($rounds as $index => [$stage, $name, $expected]) {
            $schedule['events'][] = ['id' => 100 + $index, 'startDate' => '2026-12-07T12:00:00Z', 'participantIds' => ['1', '2'], 'status' => ['type' => $index === 3 ? 'finished' : 'notStarted'], 'results' => ['1' => ['runningScore' => 30], '2' => ['runningScore' => 22]], 'tournament' => ['phaseType' => 'cup', 'stage' => $stage, 'stageName' => 'European Championship Women 2026, '.$name]];
        }
        Cache::forever('handball-euro-2026.schedule', ['data' => $schedule]);
        $this->fakeTv();
        Http::fake();
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            $matches = collect(app(HandballEuroService::class)->data($prison, app(TvGuideService::class))['matches']);
            foreach ($rounds as $index => [$_stage, $_name, $expected]) {
                $this->assertSame($expected, $matches->firstWhere('id', 100 + $index)['phase']);
            }
            foreach (['handball-em', 'handball-em/program-og-tabeller/utskrift'] as $path) {
                $response = $this->get('/'.$prison.'/'.$path)->assertOk()->assertSee('30–22')->assertDontSee('Knockout Stage');
                foreach (array_unique(array_column($rounds, 2)) as $label) $response->assertSee($label);
            }
        }
        Http::assertNothingSent();
    }

    public function test_refresh_replaces_placeholders_and_results_and_failure_retains_last_good_data(): void
    {
        $resolved = false;
        $failure = false;
        Http::fake(function ($request) use (&$resolved, &$failure) {
            if ($failure) return Http::response('unavailable', 503);
            return Http::response(str_ends_with($request->url(), '/schedule') ? $this->schedule($resolved) : $this->standings());
        });
        $service = app(HandballEuroService::class);
        $this->assertTrue($service->refresh('schedule'));
        $this->assertTrue($service->refresh('standings'));
        $this->fakeTv();
        $this->assertTrue(collect(app(HandballEuroService::class)->data('ringerike', app(TvGuideService::class))['matches'])->contains(fn ($m) => $m['home'] === 'Lag ikke avklart'));
        $resolved = true;
        $this->assertTrue($service->refresh('schedule'));
        $data = app(HandballEuroService::class)->data('ringerike', app(TvGuideService::class));
        $this->assertTrue(collect($data['matches'])->contains(fn ($m) => $m['home'] === 'Danmark'));
        $this->assertSame('30–22', collect($data['matches'])->firstWhere('id', 1)['score']);
        $failure = true;
        $this->assertFalse(app(HandballEuroService::class)->refresh('schedule'));
        $this->get('/ringerike/handball-em')->assertOk()->assertSee('Siste oppdatering feilet')->assertSee('30–22')->assertSee('Danmark');
    }

    public function test_norway_match_before_during_pause_and_after_the_match(): void
    {
        $schedule = $this->schedule();
        $this->fakeTv();
        Http::fake();
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            $schedule['events'][0]['tournament']['stageName'] = 'Hovedrunde gruppe I';
            Carbon::setTestNow(Carbon::parse('2026-12-06 19:59', 'Europe/Oslo'));
            $schedule['events'][0]['status'] = ['type' => 'notStarted'];
            Cache::forever('handball-euro-2026.schedule', ['data' => $schedule]);
            $this->get('/'.$prison.'/handball-em')->assertOk()->assertSee('Norges neste kamp')->assertSee('06.12. 20.00')->assertSee('Hovedrunde gruppe I');

            Carbon::setTestNow(Carbon::parse('2026-12-06 20:48', 'Europe/Oslo'));
            foreach (['period1', 'pauseAfterPeriod1', 'period2'] as $period) {
                $schedule['events'][0]['status'] = ['type' => 'inProgress', 'period' => ['name' => $period]];
                Cache::forever('handball-euro-2026.schedule', ['data' => $schedule]);
                $this->get('/'.$prison.'/handball-em')->assertOk()->assertSee('Norge spiller nå')->assertSee('30–22')->assertSee('Sveits');
                $this->get('/'.$prison.'/handball-em/program-og-tabeller/utskrift')->assertOk()->assertSee('Pågående kamper')->assertSee('30–22');
                $this->get('/'.$prison.'/handball-em/kamper-pa-tv/utskrift')->assertOk()->assertSee('Sveits');
            }
            $schedule['events'][0]['status'] = ['type' => 'finished'];
            Cache::forever('handball-euro-2026.schedule', ['data' => $schedule]);
            $this->get('/'.$prison.'/handball-em')->assertOk()->assertSee('Norges neste kamp')->assertSee('Nord-Makedonia')->assertDontSee('Norge spiller nå')->assertSee('30–22');
            unset($schedule['events'][1]);
            Cache::forever('handball-euro-2026.schedule', ['data' => $schedule]);
            $this->get('/'.$prison.'/handball-em')->assertOk()->assertSee('Ingen kommende kamp for Norge er avklart.');
            $schedule = $this->schedule();
        }
        Http::assertNothingSent();
    }
}
