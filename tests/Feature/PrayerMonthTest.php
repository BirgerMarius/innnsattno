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
            ['ilseng', 181, 'Stange'],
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
            ['location_id', 181], ['kommune', 'Kongsvinger'], ['location', 'Ilseng'],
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

    public function test_existing_cache_is_revalidated_in_place_without_crossing_location_or_month(): void
    {
        $rows = $this->rows();
        $key = 'prayer-times.stale.2027-01.location-146';
        Cache::forever($key, $rows);
        Cache::forever('prayer-times.fresh.2027-01.location-146', [$rows[0]]);
        Cache::forever('prayer-times.fresh.2027-01.location-181', $rows);
        Cache::forever('prayer-times.stale.2026-12.location-146', $rows);
        Http::fakeSequence()->push([], 403);
        $service = app(PrayerTimeService::class);
        $month = $service->month(new PrayerMonth(146, 2027, 1));
        $this->assertSame('Eldre reserve', $month['state']);
        $this->assertSame($rows, $month['days']);
        $this->assertSame($rows, Cache::get($key));
        $this->assertNull($month['updated']);
        $this->assertStringContainsString('avvist', $month['error']);
        $this->assertSame([], $service->cachedMonth(new PrayerMonth(181, 2027, 1))['days']);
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

    public function test_ilseng_requires_place_evidence_and_rejects_conflicting_municipality(): void
    {
        $rows = $this->rows('Oslo');
        $rows[0]['location'] = 'Ilseng';
        Http::fakeSequence()->push($rows)->push([array_diff_key($rows[1], ['kommune' => 1])]);
        $service = app(PrayerTimeService::class);
        $period = new PrayerMonth(181, 2027, 1);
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
