<?php

namespace Tests\Feature;

use App\Services\PrayerMonth;
use App\Services\PrayerV3Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PrayerV3Test extends TestCase
{
    use RefreshDatabase;

    private function rows(string $code, string $name, int $year, int $month, string $fajr = '05:00'): array
    {
        $rows = [];
        for ($day = 1; $day <= cal_days_in_month(CAL_GREGORIAN, $month, $year); $day++) {
            $rows[] = ['date' => sprintf('%04d-%02d-%02d', $year, $month, $day), 'district_code' => $code,
                'kommune' => $name, 'location' => '1', 'fajr' => $fajr, 'duhr' => '12:00', 'asr' => '15:00', 'maghrib' => '18:00', 'isha' => '20:00'];
        }
        return $rows;
    }

    public function test_year_import_is_complete_and_isolated_by_prison_and_method(): void
    {
        Http::fake(function ($request) {
            preg_match('~/(nord|sor)/(NO\d+)-(\d{4})(\d{2})\.json$~', $request->url(), $m);
            $names = ['NO3305' => 'Ringerike', 'NO3413' => 'Stange', 'NO3401' => 'Kongsvinger'];
            return Http::response($this->rows($m[2], $names[$m[2]], (int) $m[3], (int) $m[4], $m[1] === 'nord' ? '06:00' : '05:00'));
        });
        $this->artisan('prayer:v3-sync', ['--year' => '2028', '--method' => 'sor'])->assertExitCode(0);
        $this->assertSame(1098, DB::table('prayer_v3_days')->count());
        $this->artisan('prayer:v3-sync', ['--year' => '2028', '--month' => '2', '--prison' => 'ilseng', '--method' => 'nord'])->assertExitCode(0);
        $this->assertSame(29, DB::table('prayer_v3_days')->where('method', 'nord')->count());
        Cache::flush();
        $service = app(PrayerV3Service::class);
        $period = PrayerMonth::forPrison('ilseng', 2028, 2);
        $this->assertSame('05:00', $service->read($period, 'sor')['days'][0]['fajr']);
        $this->assertSame('06:00', $service->read($period, 'nord')['days'][0]['fajr']);
    }

    public function test_scheduled_year_boundary_and_resume_skip_complete_months(): void
    {
        \Carbon\Carbon::setTestNow('2027-10-01 00:30:00 Europe/Oslo');
        Http::fake(function ($request) {
            preg_match('~/(nord|sor)/(NO\d+)-(\d{4})(\d{2})\.json$~', $request->url(), $m);
            $names = ['NO3305' => 'Ringerike', 'NO3413' => 'Stange', 'NO3401' => 'Kongsvinger'];
            return Http::response($this->rows($m[2], $names[$m[2]], (int) $m[3], (int) $m[4]));
        });
        $this->artisan('prayer:v3-sync', ['--scheduled' => true, '--prison' => 'ringerike'])->assertExitCode(0);
        $this->assertSame(24, DB::table('prayer_v3_months')->count());
        Http::assertSentCount(24);
        $this->artisan('prayer:v3-sync', ['--year' => '2028', '--prison' => 'ringerike', '--resume' => true])->assertExitCode(0);
        Http::assertSentCount(24);
        \Carbon\Carbon::setTestNow();
    }

    public function test_bad_responses_preserve_data_and_corrections_are_audited(): void
    {
        $period = PrayerMonth::forPrison('ringerike', 2027, 3);
        $service = app(PrayerV3Service::class);
        $response = Http::response($this->rows('NO3305', 'Ringerike', 2027, 3));
        Http::fake(function () use (&$response) { return $response; });
        $this->assertTrue($service->sync($period));
        $response = Http::response($this->rows('NO3305', 'Ringerike', 2027, 3, '05:01'));
        $this->assertTrue($service->sync($period));
        $this->assertSame(31, DB::table('prayer_v3_corrections')->count());
        $response = Http::response([], 503);
        $this->assertFalse($service->sync($period));
        $this->assertSame('05:01', $service->read($period)['days'][0]['fajr']);
        $this->assertNotNull(DB::table('prayer_v3_months')->first()->last_error);
        $rows = $this->rows('NO3401', 'Kongsvinger', 2027, 3);
        $response = Http::response($rows);
        $this->assertFalse($service->sync($period));
        $this->assertSame(31, DB::table('prayer_v3_days')->count());
    }

    public function test_invalid_months_never_replace_the_validated_month(): void
    {
        $rows = $this->rows('NO3305', 'Ringerike', 2027, 3);
        $response = Http::response($rows);
        Http::fake(function () use (&$response) { return $response; });
        $period = PrayerMonth::forPrison('ringerike', 2027, 3);
        $service = app(PrayerV3Service::class);
        $this->assertTrue($service->sync($period));
        $missing = $rows; array_pop($missing);
        $duplicate = $rows; $duplicate[1] = $duplicate[0];
        $wrongDate = $rows; $wrongDate[0]['date'] = '2027-02-01';
        $badTime = $rows; $badTime[0]['fajr'] = '24:61';
        $missingTime = $rows; unset($missingTime[0]['isha']);
        foreach ([$missing, $duplicate, $wrongDate, $badTime, $missingTime, []] as $bad) {
            $response = Http::response($bad);
            $this->assertFalse($service->sync($period));
            $this->assertCount(31, $service->read($period)['days']);
        }
        $response = Http::response('{', 200);
        $this->assertFalse($service->sync($period));
    }

    public function test_missing_active_current_month_alerts_and_recovery_is_recorded(): void
    {
        \Carbon\Carbon::setTestNow('2027-03-12 12:00:00');
        config(['prayer_v3.active' => true, 'feedback.notification_email' => 'admin@example.test']);
        \Illuminate\Support\Facades\Mail::fake();
        $response = Http::response([], 503);
        Http::fake(function () use (&$response) { return $response; });
        $period = PrayerMonth::forPrison('ringerike', 2027, 3);
        $service = app(PrayerV3Service::class);
        $this->assertFalse($service->sync($period));
        app(\App\Services\ExternalDataMonitor::class)->evaluate();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ExternalDataIncidentMail::class);
        $response = Http::response($this->rows('NO3305', 'Ringerike', 2027, 3));
        $this->assertTrue($service->sync($period));
        $this->assertSame(0, (int) DB::table('external_data_checks')->where('service', 'bonnetid-v3-availability')->value('failure_count'));
        \Carbon\Carbon::setTestNow();
    }

    public function test_active_v3_never_uses_other_method_or_unknown_legacy_cache(): void
    {
        $period = PrayerMonth::forPrison('ringerike', 2028, 2);
        Http::fake(['*' => Http::response($this->rows('NO3305', 'Ringerike', 2028, 2))]);
        $this->assertTrue(app(PrayerV3Service::class)->sync($period, 'nord'));
        $legacy = array_map(function ($row) { $row['date'] = substr($row['date'], 8, 2).'-'.substr($row['date'], 5, 2).'-'.substr($row['date'], 0, 4); unset($row['location']); return $row; }, $this->rows('NO3305', 'Ringerike', 2028, 2));
        Cache::forever('prayer-times.irn.ringerike.146.2028-02', ['days' => $legacy, 'approved' => true, 'success' => now()->timestamp, 'error' => null]);
        config(['prayer_v3.active' => true]);
        $this->assertFalse(app(\App\Services\PrayerTimeService::class)->cachedMonth($period)['printable']);
        config(['prayer_v3.active' => false]);
        $this->assertTrue(app(\App\Services\PrayerTimeService::class)->cachedMonth($period)['printable']);
    }

    public function test_pages_do_not_fetch_and_v3_can_be_viewed_without_cache(): void
    {
        config(['prayer_v3.active' => true]);
        Http::fake(['*' => Http::response($this->rows('NO3413', 'Stange', 2028, 2))]);
        $period = PrayerMonth::forPrison('ilseng', 2028, 2);
        $this->assertTrue(app(PrayerV3Service::class)->sync($period));
        Cache::flush();
        Http::fake();
        $this->get('/ilseng/bonnetider?year=2028&month=2')->assertOk()->assertSee('29-02-2028');
        $this->get('/ilseng/bonnetider/utskrift?year=2028&month=2')->assertOk()->assertSee('29-02-2028');
        Http::assertNothingSent();
    }
}
