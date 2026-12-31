<?php

namespace Tests\Feature;

use App\Services\PrayerMonth;
use App\Services\PrayerTimeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PrayerMonthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-30 10:00', 'Europe/Oslo'));
        config()->set('services.prayer_times.api_token', 'synthetic');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function prisons(): array
    {
        return [
            ['ringerike', 146, 'Ringerike'],
            ['ilseng', 199, 'Stange'],
            ['kongsvinger', 153, 'Kongsvinger'],
        ];
    }

    private function rows(string $place = 'Ringerike', string $period = '01-2027', int $count = 31): array
    {
        return array_map(fn ($day) => [
            'date' => sprintf('%02d-%s', $day, $period), 'kommune' => $place,
            'fajr' => '6:09', 'duhr' => '12:14:00', 'asr' => '13:25:00.000',
            'maghrib' => '15:08', 'isha' => '00:05',
        ], range(1, $count));
    }

    /** @dataProvider prisons */
    public function test_full_month_then_partial_and_empty_responses_preserve_the_approved_print(string $slug, int $id, string $place): void
    {
        $rows = $this->rows($place);
        $partial = $rows;
        $partial[0]['fajr'] = '08:00';
        unset($partial[1]['isha']);
        Http::fakeSequence()->push(array_reverse($rows))->push($partial)->push([]);
        $service = app(PrayerTimeService::class);
        $period = new PrayerMonth($id, 2027, 1);
        $url = "/$slug/bonnetider/utskrift?year=2027&month=1";
        $this->get($url)->assertOk()->assertSee('Oppdatert')->assertSee('31 av 31')
            ->assertSeeInOrder(['01-01-2027', '02-01-2027', '31-01-2027'])
            ->assertSee('window.print();', false)->assertSee('30.12.2026 10:00');
        foreach (['ufullstendige', 'tom liste'] as $message) {
            Carbon::setTestNow(now()->addMinutes(15));
            $service->refreshMonth($id, 2027, 1);
            $this->assertSame($rows, $service->cachedMonth($period)['days']);
            $this->get($url)->assertOk()->assertSee('Eldre reserve')->assertSee($message)
                ->assertSee('30.12.2026 10:00')->assertSee('window.print();', false);
        }
        Http::assertSentCount(3);
    }

    /** @dataProvider prisons */
    public function test_incomplete_month_is_visible_but_does_not_start_printing(string $slug, int $id, string $place): void
    {
        $rows = $this->rows($place);
        $rows[0]['isha'] = null;
        unset($rows[1]['fajr']);
        array_pop($rows);
        Http::fakeSequence()->push($rows);
        $this->get("/$slug/bonnetider?year=2027&month=1")->assertOk()
            ->assertSee('Ufullstendig')->assertSee('28 av 31')->assertSee('Mangler')
            ->assertDontSee('Skriv ut denne måneden');
        $this->get("/$slug/bonnetider/utskrift?year=2027&month=1")->assertOk()
            ->assertSee('ikke klar for utdeling')->assertSee('Tilbake til bønnetidene')
            ->assertDontSee('window.print')->assertDontSee('afterprint')->assertDontSee('<table', false);
        $this->assertFalse(app(PrayerTimeService::class)->cachedMonth(new PrayerMonth($id, 2027, 1))['printable']);
        Http::assertSentCount(1);
    }

    public function badRows(): array
    {
        return [
            ['date', '31-01-2026'], ['date', '01-12-2026'], ['date', '32-01-2027'],
            ['date', '02-01-2027'], ['date', '2027-01-01'], ['fajr', '28:76'],
            ['duhr', '24:00'], ['isha', '23:60'], ['asr', '14:00:60'], ['maghrib', []],
            ['location_id', 199], ['kommune', 'Kongsvinger'], ['location', 'Ilseng'],
        ];
    }

    /** @dataProvider badRows */
    public function test_dates_duplicates_times_and_foreign_locations_cannot_poison_the_cache(string $field, mixed $value): void
    {
        $bad = $this->rows();
        $bad[0][$field] = $value;
        Http::fakeSequence()->push($bad);
        $month = app(PrayerTimeService::class)->month(new PrayerMonth(146, 2027, 1));
        $this->assertSame('Mangler', $month['state']);
        $this->assertFalse($month['printable']);
        $this->assertSame([], $month['days']);
    }

    public function test_leap_day_required_only_in_a_leap_year_and_partial_lists_never_self_approve(): void
    {
        $service = app(PrayerTimeService::class);
        $leap = new PrayerMonth(146, 2028, 2);
        $rows = $this->rows('Ringerike', '02-2028', 29);
        Http::fakeSequence()->push($this->rows('Ringerike', '02-2027', 28))
            ->push(array_slice($rows, 0, 28))->push([$rows[28]])->push($rows);
        $this->assertTrue($service->month(new PrayerMonth(146, 2027, 2))['printable']);
        $this->assertFalse($service->month($leap)['printable']);
        $this->assertFalse($service->month($leap, true)['printable']);
        $this->assertTrue($service->month($leap, true)['printable']);
    }

    public function test_a_later_leap_year_can_be_selected_and_printed_from_irn_cache(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-12-01 13:00', 'Europe/Oslo'));
        Http::fake();
        foreach (range(1, 12) as $month) {
            $period = new PrayerMonth(146, 2028, $month);
            Cache::forever('prayer-times.stale.'.$period->start->format('Y-m').'.location-146',
                $this->rows('Ringerike', $period->start->format('m-Y'), $period->start->daysInMonth));
        }

        $page = $this->get('/ringerike/bonnetider?year=2028&month=2')->assertOk()->assertSee('29-02-2028');
        $this->assertSame(range(1, 12), $page->viewData('available')[2028]);
        $response = $this->get('/ringerike/bonnetider/utskrift?year=2028&scope=year')->assertOk()
            ->assertSeeInOrder(['31-01-2028', '29-02-2028', '30-04-2028', '31-12-2028'])
            ->assertSee('window.print();', false)->assertDontSee('Mihrab');
        $this->assertSame(366, array_sum(array_column($response->viewData('statuses'), 'covered')));
        $this->assertSame(12, substr_count($response->getContent(), 'Kilde: IRN'));
        Http::assertNothingSent();
    }

    public function test_year_selector_discovers_distant_successful_irn_months_and_rechecks_the_cache(): void
    {
        Http::fakeSequence()->push($this->rows('Stange', '03-2030'))->push([])->push([]);
        $service = app(PrayerTimeService::class);
        $service->refreshMonth(199, 2030, 3);
        $page = $this->get('/ilseng/bonnetider')->assertOk()->assertSee('Mars 2030');
        $this->assertSame([3], $page->viewData('available')[2030]);
        $this->get('/ringerike/bonnetider')->assertDontSee('Mars 2030');
        Cache::forget('prayer-times.irn.ilseng.199.2030-03');
        $this->get('/ilseng/bonnetider')->assertDontSee('Mars 2030');
        Http::assertSentCount(3);
    }

    public function test_invalid_or_empty_print_selections_never_start_a_single_print(): void
    {
        Http::fake();
        $url = '/ringerike/bonnetider/utskrift?year=2026&scope=selected';
        $this->get($url)->assertOk()->assertSee('Velg minst én måned')->assertDontSee('window.print');
        foreach (['months=1', 'months[]=2&months[]=13', 'months[]=0', 'months[][]=1', 'months[]=1.5',
            'scope=unknown', 'year[]=2026', str_repeat('months[]=1&', 13)] as $invalid) {
            $this->get("$url&$invalid")->assertRedirect('/ringerike/bonnetider?year=2026&month=12');
        }
        Http::assertNothingSent();
    }

    public function test_existing_cache_is_revalidated_in_place_without_crossing_location_or_month(): void
    {
        $rows = $this->rows();
        $key = 'prayer-times.stale.2027-01.location-146';
        Cache::forever($key, $rows);
        Cache::forever('prayer-times.fresh.2027-01.location-146', [$rows[0]]);
        Cache::forever('prayer-times.fresh.2027-01.location-199', $rows);
        Cache::forever('prayer-times.stale.2026-12.location-146', $rows);
        Http::fakeSequence()->push([], 403);
        $service = app(PrayerTimeService::class);
        $month = $service->month(new PrayerMonth(146, 2027, 1));
        $this->assertSame('Eldre reserve', $month['state']);
        $this->assertSame($rows, $month['days']);
        $this->assertSame($rows, Cache::get($key));
        $this->assertNull($month['updated']);
        $this->assertStringContainsString('avvist', $month['error']);
        $this->assertSame([], $service->cachedMonth(new PrayerMonth(199, 2027, 1))['days']);
        $this->assertSame([], $service->cachedMonth(new PrayerMonth(146, 2026, 12))['days']);
    }

    public function test_unknown_or_swapped_location_cannot_read_another_prisons_cache(): void
    {
        Http::fake();
        Cache::forever('prayer-times.fresh.2027-01.location-146', $this->rows());
        config()->set('prisons.all.ilseng.prayer_location_id', 146);
        $this->get('/ilseng/bonnetider/utskrift?year=2027&month=1')->assertOk()
            ->assertDontSee('window.print')->assertDontSee('01-01-2027')->assertSee('Steds-ID');
        $this->artisan('prisons:validate')->assertExitCode(1);
        $this->assertSame([], app(PrayerTimeService::class)->getMonth(999, 2027, 1));
        Http::assertNothingSent();
    }

    public function test_scheduler_fetches_stange_for_ilseng_and_displays_december_but_blocks_empty_january(): void
    {
        $this->assertEquals([146 => 'ringerike', 199 => 'ilseng', 153 => 'kongsvinger'], PrayerMonth::activeLocations());
        $this->assertSame(199, config('prisons.all.ilseng.prayer_location_id'));
        $this->assertNull(config('prisons.prayer_locations.181'));

        $rows = $this->rows('Stange', '12-2026');
        $rows[14] = [
            'date' => '15-12-2026', 'location_id' => 199, 'location' => 'Stange',
            'kommune' => 'Stange', 'district_code' => 'NO3413',
            'fajr' => '06:44', 'duhr' => '12:14', 'asr' => '13:15', 'maghrib' => '15:06', 'isha' => '17:25',
        ];
        Http::fake([
            'api.bonnetid.no/prayertimes/199/2026/12/' => Http::response($rows),
            'api.bonnetid.no/prayertimes/*/2027/1/' => Http::response([]),
            '*' => Http::response([], 404),
        ]);

        $this->artisan('external-data:check-others')->assertExitCode(0);
        foreach ([146, 199, 153] as $id) {
            foreach (['2026/12', '2027/1'] as $period) {
                Http::assertSent(fn ($request) => $request->url() === "https://api.bonnetid.no/prayertimes/$id/$period/");
            }
        }
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/prayertimes/181/'));
        $this->assertDatabaseHas('external_data_checks', ['coverage_key' => '199-2026-12-30', 'usable' => true]);
        $this->assertDatabaseHas('external_data_checks', ['coverage_key' => '199-2027-01-01', 'usable' => false]);
        $this->assertDatabaseMissing('external_data_checks', ['coverage_key' => '181-2026-12-30']);
        $calls = Http::recorded()->count();

        foreach (['/ilseng/bonnetider', '/ilseng/bonnetider/utskrift'] as $path) {
            $december = $this->get($path.'?year=2026&month=12')->assertOk()
                ->assertSee('Ilseng fengsel')->assertSee('31 av 31')
                ->assertSeeInOrder(['15-12-2026', '06:44', '12:14', '13:15', '15:06', '17:25', '16-12-2026']);
            if (str_ends_with($path, '/utskrift')) {
                $december->assertSee('window.print();', false);
            }
            $this->get($path.'?year=2027&month=1')->assertOk()
                ->assertSee('0 av 31')->assertSee('tom liste')->assertSee('ikke klar for utdeling')
                ->assertDontSee('15-12-2026')->assertDontSee('window.print')->assertDontSee('afterprint');
        }
        Http::assertSentCount($calls);
    }

    public function test_retired_location_and_oslo_metadata_are_rejected_independently(): void
    {
        $service = app(PrayerTimeService::class);
        $this->assertSame([], $service->getMonth(181, 2026, 12));
        Http::assertNothingSent();

        $sequence = Http::fakeSequence();
        $conflicts = ['location_id' => 181, 'location' => 'Oslo', 'kommune' => 'Oslo', 'district_code' => 'NO0301'];
        foreach ($conflicts as $field => $value) {
            $rows = $this->rows('Stange', '12-2026');
            $rows[0][$field] = $value;
            $sequence->push($rows);
        }
        foreach ($conflicts as $field => $value) {
            $month = $service->month(new PrayerMonth(199, 2026, 12), true);
            $this->assertSame([], $month['days'], $field);
            $this->assertFalse($month['printable']);
        }
    }

    public function test_retired_cache_keys_are_never_read_as_a_reserve_even_if_rows_look_valid(): void
    {
        $rows = $this->rows('Stange', '12-2026');
        $old = [
            'prayer-times.irn.ilseng.181.2026-12' => [
                'days' => $rows, 'approved' => true, 'success' => now()->timestamp, 'error' => null,
            ],
            'prayer-times.fresh.2026-12.location-181' => $rows,
            'prayer-times.stale.2026-12.location-181' => $this->rows('Oslo', '12-2026'),
        ];
        foreach ($old as $key => $data) {
            Cache::forever($key, $data);
        }
        Http::fakeSequence()->push([]);
        $this->get('/ilseng/bonnetider/utskrift?year=2026&month=12')
            ->assertOk()->assertSee('0 av 31')->assertDontSee('window.print');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/prayertimes/199/2026/12/'));
        $this->assertSame([], Cache::get('prayer-times.irn.ilseng.199.2026-12')['days']);
        foreach ($old as $key => $data) {
            $this->assertSame($data, Cache::get($key));
        }
    }

    public function test_ilseng_requires_place_evidence_and_rejects_conflicting_municipality(): void
    {
        $rows = $this->rows('Oslo');
        $rows[0]['location'] = 'Stange';
        Http::fakeSequence()->push($rows)->push([array_diff_key($rows[1], ['kommune' => 1])]);
        $service = app(PrayerTimeService::class);
        $period = new PrayerMonth(199, 2027, 1);
        foreach ([1, 2] as $attempt) {
            $this->assertSame([], $service->month($period, true)['days']);
        }
    }

    public function test_empty_and_denied_responses_have_distinct_statuses_in_admin_without_live_dashboard_calls(): void
    {
        Http::fakeSequence()->push([])->push([], 401)->push($this->rows('Kongsvinger'));
        $service = app(PrayerTimeService::class);
        foreach ($this->prisons() as [$slug, $id]) {
            $service->refreshMonth($id, 2027, 1);
        }
        $this->get('/ringerike/bonnetider/utskrift?year=2027&month=1')
            ->assertOk()->assertSee('tom liste')->assertDontSee('window.print');
        $this->withSession(['admin_authenticated' => true])->get('/adm')->assertOk()
            ->assertSee('01.2027 · Mangler')->assertSee('0 av 31 komplette dager')
            ->assertSee('tom liste')->assertSee('Tilgangen til Bønnetid.no ble avvist')
            ->assertSee('01.2027 · Oppdatert')->assertSee('31 av 31 komplette dager')
            ->assertSee('Siste komplette oppdatering 30.12.2026 10:00');
        Http::assertSentCount(3);
    }
}
