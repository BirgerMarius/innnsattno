<?php

namespace Tests\Feature;

use App\Services\TvGuideService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StrimFootballIdentityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-12-14 13:00', 'Europe/Oslo'));
        config()->set('prisons.all.ringerike.tv_channels', ['tv3-plus']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function fixture(): array
    {
        return ['homeTeam' => 'Hull City', 'awayTeam' => 'Tottenham', 'startsAt' => Carbon::parse('2026-12-14 21:00', 'Europe/Oslo'), 'isFinished' => false];
    }

    private function vg(string $name = ''): array
    {
        return ['id' => 507778586, 'title' => ['id' => 667043, 'type' => 'sportsTitle', 'slug' => 'premier-league', 'title' => 'Premier League'], 'sportsEvent' => ['id' => 800350, 'name' => $name], 'startsAt' => '2026-12-14T19:55:00Z', 'endsAt' => '2026-12-14T22:00:00Z', 'isLive' => true, 'isRerun' => false];
    }

    private function strim(array $changes = []): array
    {
        return array_replace(['broadcastId' => '1329432260220', 'name' => 'Hull City - Tottenham', 'seriesName' => 'Hull City - Tottenham', 'description' => 'Premier League.', 'broadcastedTime' => '2026-12-14T19:55:00Z', 'originChannel' => ['channelId' => 71]], $changes);
    }

    private function refresh(array $vg, array $strim, array $fixtures, int $status = 200): array
    {
        Cache::forever('schibsted_sports.premier_league.9186.last_good', ['matches' => $fixtures]);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'tvguide.vg.no/*' => Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => [$vg]]]),
            'contentsearch.rikstv.no/1/channel/71/epg/*' => Http::response($strim, $status),
        ]);
        $service = app(TvGuideService::class);
        $this->assertTrue($service->refreshSchedule(now('Europe/Oslo'), ['tv3-plus'], 'ringerike'));
        return $service->getSchedule(now('Europe/Oslo'), ['tv3-plus'], 'ringerike')[0]['listings'][0];
    }

    public function test_strim_identifies_fixture_and_page_and_print_share_result_without_requests(): void
    {
        $listing = $this->refresh($this->vg(), [$this->strim()], [$this->fixture()]);
        $this->assertSame(['source' => 'strim', 'name' => 'Hull City – Tottenham', 'broadcastId' => 'strim:1329432260220'], $listing['matchIdentity']);
        $this->assertSame($this->vg()['startsAt'], $listing['startsAt']);
        $this->assertSame($this->vg()['sportsEvent'], $listing['sportsEvent']);
        $before = Http::recorded()->count();
        foreach (['/ringerike/ukens-fotball-pa-tv', '/ringerike/ukens-fotball-pa-tv/utskrift'] as $url) {
            $response = $this->get($url)->assertOk()->assertSee('Hull City')->assertSee('Tottenham')->assertDontSee('Kamp ikke bekreftet');
            $this->assertSame('strim', $response->viewData('weeklyFootball')['matches'][0]['matchIdentitySource']);
            $this->assertSame('20:55', $response->viewData('weeklyFootball')['matches'][0]['startsAt']->format('H:i'));
        }
        $this->get('/ringerike/tv-utskrift')->assertOk()
            ->assertSee('Premier League: Hull City – Tottenham')->assertSee('20:55')
            ->assertSee('ringerike-tv-print__listing ringerike-tv-print__listing--live-premier-league', false);
        $this->assertSame($before, Http::recorded()->count());
    }

    public function test_wrong_channel_or_time_and_conflicting_or_ambiguous_data_remain_unresolved(): void
    {
        $cases = [
            [[$this->strim(['originChannel' => ['channelId' => 69]])], [$this->fixture()], $this->vg()],
            [[$this->strim(['broadcastedTime' => '2026-12-14T20:01:00Z'])], [$this->fixture()], $this->vg()],
            [[$this->strim(['name' => 'Arsenal - Chelsea'])], [$this->fixture()], $this->vg()],
            [[$this->strim(['description' => 'Champions League'])], [$this->fixture()], $this->vg()],
            [[$this->strim(), $this->strim(['broadcastId' => 'other'])], [$this->fixture()], $this->vg()],
            [[$this->strim()], [$this->fixture(), $this->fixture()], $this->vg()],
            [[$this->strim()], [$this->fixture()], array_merge($this->vg(), ['subtitle' => 'Arsenal - Chelsea'])],
            [[$this->strim()], [], $this->vg()],
        ];
        foreach ($cases as $index => [$rows, $fixtures, $vg]) {
            Cache::flush();
            $listing = $this->refresh($vg, $rows, $fixtures);
            $this->assertArrayNotHasKey('matchIdentity', $listing, 'Case '.$index);
            $this->get('/ringerike/tv-utskrift')->assertOk()->assertDontSee('Hull City – Tottenham')
                ->assertDontSee('ringerike-tv-print__listing ringerike-tv-print__listing--live-premier-league', false);
        }
    }

    public function test_unavailable_strim_leaves_the_broadcast_unresolved(): void
    {
        $this->assertArrayNotHasKey('matchIdentity', $this->refresh($this->vg(), [], [$this->fixture()], 503));
    }

    public function test_generic_vg_event_name_can_be_supplemented(): void
    {
        $listing = $this->refresh($this->vg('Premier League'), [$this->strim()], [$this->fixture()]);
        $this->assertSame('strim', $listing['matchIdentity']['source']);
        $this->get('/ringerike/ukens-fotball-pa-tv')->assertOk()->assertDontSee('Kamp ikke bekreftet')->assertSee('Hull City');
        $this->get('/ringerike/tv-utskrift')->assertOk()->assertSee('Premier League: Hull City – Tottenham');
    }

    public function test_identified_vg_does_not_request_strim(): void
    {
        $identified = $this->vg('Hull City - Tottenham');
        $this->assertSame($identified, $this->refresh($identified, [$this->strim()], [$this->fixture()]));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'contentsearch.rikstv.no'));
    }
}
