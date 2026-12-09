<?php

namespace Tests\Feature;

use App\Services\WeatherForecastService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FrontPageWeatherTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-07-23 10:15:00', 'Europe/Oslo'));
        Cache::flush();
        Http::fake([
            'api.met.no/*' => Http::response(['properties' => [
                'meta' => ['updated_at' => '2026-07-23T07:00:00Z'],
                'timeseries' => [[
                    'time' => '2026-07-23T09:00:00Z',
                    'data' => ['instant' => ['details' => ['air_temperature' => 12]],
                        'next_1_hours' => ['summary' => ['symbol_code' => 'rain'], 'details' => ['precipitation_amount' => 0]]],
                ]],
            ]], 200),
            '*' => Http::response(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_each_prison_shows_its_own_cached_forecast_without_http(): void
    {
        foreach (['ringerike' => 11, 'ilseng' => 22, 'kongsvinger' => 33] as $slug => $temperature) {
            $forecast = $this->forecast($temperature, 0);
            $forecast['days'] = $this->days();
            Cache::put("weather.$slug.forecast", $forecast, 1800);
        }
        foreach (['ringerike' => [11, 'Tyristrand'], 'ilseng' => [22, 'Ilseng fengsel'], 'kongsvinger' => [33, 'Kongsvinger fengsel – Vardåsveien 190']] as $slug => [$temperature, $location]) {
            $this->get('/'.$slug)->assertOk()->assertSee($temperature.' °C')
                ->assertSee('kl. 11:00')->assertSee('Nedbør neste time: 0,0 mm')
                ->assertSee($location)->assertSee('Fre')->assertSee('Lør')->assertSee('4–13 °C')->assertSee('5–14 °C')
                ->assertSee('href="/'.$slug.'/vaer" class="front-page-weather__link"', false)->assertDontSee('Se langtidsvarsel')
                ->assertSee('class="front-page-weather"', false)
                ->assertSee('href="/'.$slug.'/vaer" class="btn btn-primary btn-lg front-page-btn"', false)->assertDontSee('Lagret varsel');
        }
        $this->assertNoMetRequests();
    }

    public function test_all_prisons_can_show_daily_data_without_hourly_data_and_hide_empty_forecasts(): void
    {
        foreach (['ringerike' => 'Tyristrand', 'ilseng' => 'Ilseng fengsel', 'kongsvinger' => 'Kongsvinger fengsel – Vardåsveien 190'] as $slug => $location) {
            Cache::put("weather.$slug.forecast", ['days' => $this->days()], 1800);
            $this->get('/'.$slug)->assertOk()->assertSee($location)->assertSee('4–13 °C')->assertSee('5–14 °C')
                ->assertDontSee('kl. 11:00')->assertSee('href="/'.$slug.'/vaer" class="front-page-weather__link"', false);
            Cache::put("weather.$slug.forecast", ['days' => []], 1800);
            $this->get('/'.$slug)->assertOk()->assertDontSee('class="front-page-weather"', false)
                ->assertSee('href="/'.$slug.'/vaer" class="btn btn-primary btn-lg front-page-btn"', false);
        }
        $this->assertNoMetRequests();
    }

    public function test_only_valid_next_two_calendar_days_are_shown(): void
    {
        $days = $this->days();
        $days[] = ['date' => Carbon::parse('2026-07-26', 'Europe/Oslo'), 'icon' => '☀️', 'temperature_min' => 90, 'temperature_max' => 99];
        $days[] = ['date' => null, 'icon' => '☀️', 'temperature_min' => 90, 'temperature_max' => 99];
        $days[1]['temperature_max'] = null;
        Cache::put('weather.ringerike.forecast', ['days' => $days], 1800);
        $this->get('/ringerike')->assertOk()->assertSee('4–13 °C')->assertDontSee('5–14 °C')->assertDontSee('90–99 °C');
        $this->assertNoMetRequests();
    }

    public function test_stale_forecast_and_missing_precipitation(): void
    {
        Cache::put('weather.ilseng.forecast.stale', $this->forecast(8, null), 1800);
        $this->get('/ilseng')->assertOk()->assertSee('8 °C')->assertSee('Lagret varsel')
            ->assertSee('23.07.2026 kl. 09:00')->assertDontSee('Nedbør neste time:');
        $this->get('/ringerike')->assertOk()->assertDontSee('class="front-page-weather"', false)
            ->assertSee('href="/ringerike/vaer"', false)->assertDontSee('8 °C');
        $this->assertNoMetRequests();
    }

    public function test_old_format_expired_points_and_empty_cache_keep_the_link(): void
    {
        Cache::put('weather.ringerike.forecast', ['days' => []], 1800);
        $old = $this->forecast(19, 1);
        $old['hours'][0]['time'] = Carbon::parse('2026-07-23 10:00', 'Europe/Oslo');
        Cache::put('weather.ringerike.forecast.stale', $old, 1800);
        foreach (['ringerike', 'kongsvinger'] as $slug) {
            $this->get('/'.$slug)->assertOk()->assertDontSee('class="front-page-weather"', false)
                ->assertSee('href="/'.$slug.'/vaer"', false)->assertDontSee('19 °C');
        }
        $this->assertNoMetRequests();
    }

    public function test_reserve_is_used_when_fresh_cache_has_no_current_point_and_tv_is_disabled(): void
    {
        config()->set('prisons.all.kongsvinger.features.tv', false);
        Cache::put('weather.kongsvinger.forecast', ['days' => []], 1800);
        Cache::put('weather.kongsvinger.forecast.stale', $this->forecast(7, 1.2), 1800);
        $this->get('/kongsvinger')->assertOk()->assertSee('7 °C')->assertSee('Lagret varsel')
            ->assertSee('Nedbør neste time: 1,2 mm')->assertSee('href="/kongsvinger/vaer" class="btn btn-primary btn-lg front-page-btn"', false);
        $this->assertNoMetRequests();
    }

    public function test_fetch_stores_hourly_points_alongside_daily_forecast(): void
    {
        $forecast = app(WeatherForecastService::class)->forecast('kongsvinger');
        $this->assertNotEmpty($forecast['days']);
        $this->assertSame(0, $forecast['hours'][0]['precipitation_1h']);
        $this->get('/kongsvinger')->assertOk()->assertSee('12 °C')->assertSee('Nedbør neste time: 0,0 mm');
        $this->assertCount(1, Http::recorded(fn ($request) => str_contains($request->url(), 'api.met.no')));
    }

    private function forecast(int $temperature, $precipitation): array
    {
        return ['updated_at' => Carbon::parse('2026-07-23 09:00', 'Europe/Oslo'), 'days' => [], 'hours' => [[
            'time' => Carbon::parse('2026-07-23 11:00', 'Europe/Oslo'), 'temperature' => $temperature,
            'icon' => '⛅', 'description' => 'Delvis skyet', 'precipitation_1h' => $precipitation,
        ]]];
    }

    private function days(): array
    {
        return [
            ['date' => Carbon::parse('2026-07-24 12:00', 'Europe/Oslo'), 'icon' => '☀️', 'description' => 'Klart', 'temperature_min' => 4, 'temperature_max' => 13],
            ['date' => Carbon::parse('2026-07-25 12:00', 'Europe/Oslo'), 'icon' => '☁️', 'description' => 'Skyet', 'temperature_min' => 5, 'temperature_max' => 14],
        ];
    }

    private function assertNoMetRequests(): void
    {
        $this->assertCount(0, Http::recorded(fn ($request) => str_contains($request->url(), 'api.met.no')));
    }
}
