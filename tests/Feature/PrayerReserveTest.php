<?php

namespace Tests\Feature;

use App\Mail\ExternalDataIncidentMail;
use App\Services\ExternalDataMonitor;
use App\Services\PlannedSiteChangesService;
use App\Services\PrayerMonth;
use App\Services\PrayerTimeService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PrayerReserveTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;
    private string $base;
    private PrayerMonth $period;
    private PrayerTimeService $service;
    private array $candidate;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-01-01 08:00', 'Europe/Oslo'));
        CarbonImmutable::setTestNow(now());
        Mail::fake();
        $this->directory = sys_get_temp_dir().'/prayer-'.bin2hex(random_bytes(10));
        mkdir($this->directory, 0700);
        $this->base = $this->directory.'/ilseng-2027-01';
        $this->period = PrayerMonth::forPrison('ilseng', 2027, 1);
        $this->service = app(PrayerTimeService::class);
        $days = array_map(fn ($n) => [
            'date' => sprintf('%02d-01-2027', $n), 'location_id' => 199,
            'kommune' => 'Stange', 'district_code' => 'NO3413',
            'fajr' => '06:01', 'duhr' => '12:02', 'asr' => '13:03', 'maghrib' => '15:04', 'isha' => '17:05',
        ], range(1, 31));
        $lines = array_map(fn ($n) => sprintf('%02d|06:01|12:02|13:03|15:04|17:05', $n), range(1, 31));
        $checksum = hash('sha256', implode("\n", $lines));
        config([
            'prayer_reserve.directory' => $this->directory,
            'prayer_reserve.ilseng.minutes' => $checksum,
            'services.prayer_times.api_token' => 'synthetic',
            'feedback.notification_email' => 'monitor@example.test',
        ]);
        $this->candidate = [
            'prison' => 'ilseng', 'municipality' => 'Stange', 'location_id' => 199, 'district_code' => 'NO3413',
            'year' => 2027, 'month' => 1, 'timezone' => 'Europe/Oslo', 'method' => 'Mihrab Methods',
            'version' => '1.40.1', 'authority' => 'norway', 'revision' => 1, 'corrections' => true,
            'generated_at' => '2026-12-30T17:00:00.000000+00:00', 'checked_at' => '2026-12-30T18:10:00.000000+00:00',
            'reference' => 'https://bonnetid.no/loc/NO3413', 'compared' => 155, 'exact' => 155,
            'minutes_sha256' => $checksum, 'approval' => 'pending', 'days' => $days,
        ];
        $this->install($this->candidate);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function install(array $candidate): void
    {
        $raw = json_encode($candidate, JSON_THROW_ON_ERROR);
        $hash = hash('sha256', $raw);
        config(['prayer_reserve.ilseng.file' => $hash]);
        file_put_contents($this->base.'.json', $raw);
        file_put_contents($this->base.'.approved', $hash."\n");
        file_put_contents($this->base.'.active', $hash."\n");
    }

    public function test_empty_primary_shows_only_local_month_and_still_alerts_for_irn(): void
    {
        Http::fake(['*' => Http::response([])]);
        for ($i = 0; $i < 3; $i++) {
            $this->service->refreshMonth(199, 2027, 1);
            app(ExternalDataMonitor::class)->evaluate();
            Carbon::setTestNow(now()->addMinutes(5));
        }
        Mail::assertSent(ExternalDataIncidentMail::class, fn ($mail) => $mail->state === 'critical' && $mail->service === 'bonnetid-no');
        $this->assertDatabaseHas('external_data_checks', [
            'coverage_key' => '199-2027-01-01', 'usable' => false, 'failure_count' => 3, 'last_success_at' => null,
        ]);
        $saved = Cache::get('prayer-times.irn.ilseng.199.2027-01');
        $this->assertSame([], $saved['days']);
        $this->assertNull($saved['success']);
        $this->assertFalse($saved['approved']);

        foreach (['', '/utskrift'] as $suffix) {
            $response = $this->get('/ilseng/bonnetider'.$suffix.'?year=2027&month=1')->assertOk()
                ->assertSee('Lokal, kontrollert reserve')->assertSee('Mihrab Methods 1.40.1')
                ->assertSee('30.12.2026 19:10')->assertSee('31-01-2027')->assertSee('tom liste')
                ->assertDontSee('Kilde: IRN')->assertDontSee('Kilde: Bonnetid.no');
            if ($suffix) {
                $response->assertSee('window.print();', false);
            }
        }
        $this->withSession(['admin_authenticated' => true])->get('/adm?planned_changes_display=all')
            ->assertOk()->assertSee('Valgt kilde: Mihrab Methods')->assertSee('Januarreserve utløper for Ilseng fengsel');
        Http::assertSentCount(4);
    }

    public function test_partial_irn_is_never_mixed_and_a_complete_match_wins_even_from_cache(): void
    {
        $days = $this->candidate['days'];
        $days[0]['fajr'] = '6:01:59';
        Http::fakeSequence()->push([['fajr' => '06:55'] + $days[0]])->push(array_reverse($days))->push([]);
        $status = $this->service->month($this->period);
        $this->assertSame($this->candidate['days'], $status['days']);
        $this->assertSame('06:55', Cache::get('prayer-times.irn.ilseng.199.2027-01')['days'][0]['fajr']);
        $status = $this->service->month($this->period, true);
        $this->assertSame('IRN', $status['source']);
        $this->assertStringContainsString('155 av 155', $status['comparison']);
        $this->assertSame($days, $status['days']);
        $this->get('/ilseng/bonnetider/utskrift')->assertOk()->assertSee('Kilde: IRN')
            ->assertDontSee('Mihrab')->assertSee('window.print();', false);
        $this->assertSame('IRN', $this->service->month($this->period, true)['source']);
        $this->assertSame($this->candidate, json_decode(file_get_contents($this->base.'.json'), true));
    }

    public function test_last_minute_conflict_blocks_publication_and_warns_admin_even_after_new_failure(): void
    {
        $days = $this->candidate['days'];
        $days[30]['isha'] = '17:06';
        Http::fakeSequence()->push([])->push($days)->push([])->push($this->candidate['days']);
        $this->assertTrue($this->service->month($this->period)['printable']);
        $this->assertFalse($this->service->month($this->period, true)['printable']);
        $this->get('/ilseng/bonnetider')->assertOk()->assertSee('Sperret')->assertDontSee('17:06')->assertDontSee('17:05');
        $this->get('/ilseng/bonnetider/utskrift')->assertOk()->assertDontSee('window.print');
        $this->withSession(['admin_authenticated' => true])->get('/adm')->assertOk()
            ->assertSee('Avvik mellom IRN og januarreserven')->assertSee('Manuell vurdering');
        Http::assertSentCount(2);
        unlink($this->base.'.active');
        $this->assertFalse($this->service->month($this->period, true)['printable']);
        $this->assertSame('IRN', $this->service->month($this->period, true)['source']);
    }

    public function test_invalid_metadata_or_incomplete_days_fail_even_with_new_file_hash(): void
    {
        foreach (['prison' => 'ringerike', 'municipality' => 'Oslo', 'district_code' => 'NO0301',
            'location_id' => 181, 'year' => 2028, 'month' => 2, 'exact' => 154, 'compared' => 154,
            'minutes_sha256' => 'wrong', 'version' => 'unknown', 'approval' => 'approved',
            'generated_at' => null, 'checked_at' => 'invalid'] as $key => $invalid) {
            $this->install([$key => $invalid] + $this->candidate);
            $this->assertFalse($this->service->cachedMonth($this->period)['printable'], $key);
        }
        foreach (['date' => '02-01-2027', 'district_code' => 'NO3401', 'location_id' => 146,
            'kommune' => 'Oslo', 'asr' => null, 'isha' => '17:04', 'fajr' => '25:01'] as $key => $invalid) {
            $bad = $this->candidate;
            $bad['days'][0][$key] = $invalid;
            $this->install($bad);
            $this->assertFalse($this->service->cachedMonth($this->period)['printable'], $key);
        }
        array_pop($this->candidate['days']);
        $this->install($this->candidate);
        $this->assertFalse($this->service->cachedMonth($this->period)['printable']);
    }

    public function test_withdrawal_deactivation_and_corruption_are_effective_without_cache_clear(): void
    {
        foreach (['approved', 'active', 'json'] as $suffix) {
            $path = $this->base.'.'.$suffix;
            $this->assertTrue($this->service->cachedMonth($this->period)['printable']);
            unlink($path);
            $this->assertFalse($this->service->cachedMonth($this->period)['printable']);
            file_put_contents($path, 'invalid');
            $this->assertFalse($this->service->cachedMonth($this->period)['printable']);
            $this->install($this->candidate);
        }
        $this->assertFalse($this->service->cachedMonth(new PrayerMonth(146, 2027, 1))['printable']);
        $this->assertFalse($this->service->cachedMonth(new PrayerMonth(199, 2026, 1))['printable']);
        foreach (range(2, 12) as $month) {
            $this->assertFalse($this->service->cachedMonth(new PrayerMonth(199, 2027, $month))['printable']);
        }
    }

    public function test_planned_changes_follow_activation_and_the_public_window(): void
    {
        $events = fn () => collect(app(PlannedSiteChangesService::class)->upcoming(now()))
            ->filter(fn ($e) => str_starts_with($e['title'], 'Januarreserve'))
            ->map(fn ($e) => $e['date']->format('Y-m-d H:i'))->values()->all();
        $start = '2026-12-01 00:00';
        $end = '2027-02-01 00:00';
        foreach ([['2026-11-30 23:59', false, [$start, $end]], [$start, true, [$end]],
            ['2027-01-31 23:59', true, [$end]], [$end, false, []]] as [$time, $printable, $expected]) {
            Carbon::setTestNow(Carbon::parse($time, 'Europe/Oslo'));
            $this->assertSame($printable, $this->service->cachedMonth($this->period)['printable']);
            $this->assertSame($expected, $events());
        }
        Carbon::setTestNow(Carbon::parse($start, 'Europe/Oslo'));
        unlink($this->base.'.approved');
        $this->assertSame([], $events());
    }
}
