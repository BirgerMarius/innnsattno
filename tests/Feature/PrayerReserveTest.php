<?php

namespace Tests\Feature;

use App\Mail\ExternalDataIncidentMail;
use App\Services\ExternalDataMonitor;
use App\Services\MihrabCertification;
use App\Services\PlannedSiteChangesService;
use App\Services\PrayerMonth;
use App\Services\PrayerTimeService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
        $months = config('prayer_reserve.months');
        $months['ilseng-2027-01.json'] = ['file' => $hash, 'minutes' => $this->period->minutesChecksum($this->candidate['days'])];
        config(['prayer_reserve.months' => $months]);
        file_put_contents($this->base.'.json', $raw);
        file_put_contents($this->base.'.approved', $hash."\n");
        file_put_contents($this->base.'.active', $hash."\n");
    }

    public function test_empty_primary_shows_only_local_month_and_keeps_irn_failures_without_mail(): void
    {
        Http::fake(['*' => Http::response([])]);
        for ($i = 0; $i < 3; $i++) {
            $this->service->refreshMonth(199, 2027, 1);
            app(ExternalDataMonitor::class)->evaluate();
            Carbon::setTestNow(now()->addMinutes(5));
        }
        Mail::assertNothingSent();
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
        $this->withSession(['admin_authenticated' => true])->get('/adm?planned_changes=all&planned_changes_display=all')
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
            ->assertSee('Avvik mellom IRN og januarreserven')->assertSee('Manuell vurdering')
            ->assertSee('31-01-2027 isha · IRN 17:06 · Mihrab 17:05');
        app(ExternalDataMonitor::class)->evaluate();
        Mail::assertSent(ExternalDataIncidentMail::class, fn ($mail) => $mail->service === 'mihrab-ilseng'
            && str_contains($mail->coverages[0]->description, '31-01-2027 isha'));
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

    private function yearFiles(): void
    {
        $months = [];
        foreach (config('prayer_reserve.places') as $slug => $place) {
            foreach (range(1, 12) as $number) {
                $period = new PrayerMonth($place['id'], 2027, $number);
                $days = [];
                foreach (range(1, $period->start->daysInMonth) as $day) {
                    $days[] = [
                        'date' => sprintf('%02d-%02d-2027', $day, $number), 'location_id' => $place['id'],
                        'kommune' => $place['name'], 'district_code' => $place['code'],
                    ] + $this->candidate['days'][0];
                }
                $minutes = $period->minutesChecksum($days);
                $payload = [
                    'prison' => $slug, 'municipality' => $place['name'], 'district_code' => $place['code'],
                    'location_id' => $place['id'], 'month' => $number, 'minutes_sha256' => $minutes, 'days' => $days,
                ] + ($number === 1 ? ['reference' => 'https://bonnetid.no/loc/'.$place['code']] : [
                    'reference' => 'Mihrab Methods 2026-12-31', 'compared' => 0, 'exact' => 0,
                    'coordinates' => $place['coordinates'],
                    'corrections_sha256' => config('prayer_reserve.norway.corrections.sha256'),
                ]) + $this->candidate;
                $base = $slug.'-'.$period->start->format('Y-m');
                $raw = json_encode($payload, JSON_THROW_ON_ERROR);
                $file = hash('sha256', $raw);
                $months[$base.'.json'] = compact('file', 'minutes');
                file_put_contents($this->directory.'/'.$base.'.json', $raw);
                if ($number === 1) {
                    foreach (['approved', 'active'] as $marker) {
                        file_put_contents($this->directory.'/'.$base.'.'.$marker, $file."\n");
                    }
                }
            }
        }
        config(['prayer_reserve.months' => $months, 'prayer_reserve.manifest' => hash('sha256', json_encode($months))]);
    }

    private function certificate(): array
    {
        return ['norway' => ['checkedAt' => '2026-12-30'] + config('prayer_reserve.norway')];
    }

    private function activateYear(): void
    {
        $this->yearFiles();
        foreach (['approved', 'active'] as $marker) {
            file_put_contents($this->directory.'/mihrab-2027.'.$marker, config('prayer_reserve.manifest')."\n");
        }
    }

    public function test_approval_requires_live_certification_and_all_files_and_activation_is_separate(): void
    {
        $this->yearFiles();
        $bad = $this->certificate();
        $bad['norway']['revision']++;
        $ok = $this->certificate();
        Http::fakeSequence()->push($bad)->push($ok)->push($ok)->push($ok)->push($ok)->push($ok);
        $february = new PrayerMonth(199, 2027, 2);
        $this->artisan('prayer:reserve approve')->assertFailed();
        $this->assertFileDoesNotExist($this->directory.'/mihrab-2027.approved');
        $this->artisan('prayer:reserve activate')->assertFailed();
        $this->artisan('prayer:reserve approve')->assertSuccessful();
        $this->assertFalse($this->service->cachedMonth($february)['printable']);
        $path = $this->directory.'/kongsvinger-2027-12.json';
        $original = file_get_contents($path);
        file_put_contents($path, 'broken');
        $this->artisan('prayer:reserve activate')->assertFailed();
        file_put_contents($path, $original);
        $this->artisan('prayer:reserve activate')->assertSuccessful();
        $this->artisan('prayer:reserve activate')->assertFailed();
        $this->assertTrue($this->service->cachedMonth($february)['printable']);
        $this->withSession(['admin_authenticated' => true])->get('/adm?planned_changes=all&planned_changes_display=all')
            ->assertOk()->assertSee('365 av 365 dager')->assertSee('metoderevisjon 1')
            ->assertSee('Årsreserve for bønnetider utløper for Ilseng fengsel')
            ->assertSee('01.01.2028 00:00')->assertSee(config('prayer_reserve.norway.corrections.sha256'));
        Http::assertSentCount(6);
        unlink($this->directory.'/mihrab-2027.active');
        $this->assertFalse($this->service->cachedMonth($february)['printable']);
        $this->assertTrue($this->service->cachedMonth($this->period)['printable']);
    }

    public function test_annual_window_month_boundaries_and_no_advance_print_into_2028(): void
    {
        $this->activateYear();
        Http::fake(['*' => Http::response([])]);
        $events = fn () => collect(app(PlannedSiteChangesService::class)->upcoming(now()))
            ->filter(fn ($e) => str_starts_with($e['title'], 'Årsreserve'))
            ->map(fn ($e) => $e['date']->format('Y-m-d H:i'))->values()->all();
        Carbon::setTestNow(Carbon::parse('2026-12-30 23:59:59', 'Europe/Oslo'));
        $this->assertSame(array_merge(array_fill(0, 3, '2026-12-31 00:00'), array_fill(0, 3, '2028-01-01 00:00')), $events());
        $this->assertFalse($this->service->cachedMonth(new PrayerMonth(199, 2027, 2))['printable']);
        Carbon::setTestNow(now()->addSecond());
        $this->assertTrue($this->service->cachedMonth(new PrayerMonth(199, 2027, 2))['printable']);
        $this->assertSame(array_fill(0, 3, '2028-01-01 00:00'), $events());
        $this->withSession(['admin_authenticated' => true])->get('/adm?planned_changes=all&planned_changes_display=all')
            ->assertOk()->assertDontSee('Årsreserve for bønnetider åpner')
            ->assertSee('Årsreserve for bønnetider utløper for Ilseng fengsel')->assertSee('01.01.2028 00:00');
        foreach (range(1, 12) as $month) {
            $start = Carbon::createMidnightDate(2027, $month, 1, 'Europe/Oslo');
            Carbon::setTestNow($start->copy()->subMinute());
            $this->get('/ilseng/bonnetider/utskrift?year=2027&month='.$month)
                ->assertOk()->assertSee($start->endOfMonth()->format('d-m-Y'))->assertSee('window.print();', false);
        }
        Carbon::setTestNow(Carbon::parse('2027-12-31 23:59', 'Europe/Oslo'));
        $this->assertSame(array_fill(0, 3, '2028-01-01 00:00'), $events());
        $this->get('/ilseng/bonnetider/utskrift?year=2028&month=1')->assertDontSee('window.print')->assertDontSee('Mihrab');
        $this->get('/ilseng/bonnetider/utskrift')->assertSee('Mihrab');
        Carbon::setTestNow(now()->addMinute());
        $this->assertSame([], $events());
        $this->get('/ilseng/bonnetider/utskrift?year=2027&month=12')->assertDontSee('window.print')->assertDontSee('Mihrab');
    }

    public function test_advance_navigation_and_print_sets_for_all_prisons_use_only_local_data(): void
    {
        $this->activateYear();
        Carbon::setTestNow(Carbon::parse('2026-12-31 11:07:06', 'Europe/Oslo'));
        Http::fake(['*' => Http::response([])]);
        foreach (PrayerMonth::activeLocations() as $id => $slug) {
            $url = "/$slug/bonnetider";
            $print = "$url/utskrift?year=2027";
            $name = config("prisons.all.$slug.name");
            $this->get($url)->assertOk()->assertSee('Desember 2026')
                ->assertSee('Skriv ut neste måned')->assertSee('Skriv ut valgte måneder')->assertSee('Skriv ut hele året');
            foreach (range(1, 12) as $month) {
                $page = $this->get("$url?year=2027&month=$month")->assertOk()
                    ->assertSee($name)->assertSee('Mihrab Methods')->assertSee('Skriv ut denne måneden')
                    ->assertSee('Måned og år')->assertSee('År for utskrift');
                $this->assertSame(range(1, 12), $page->viewData('available')[2027]);
                $this->assertSame($month === 1 ? 12 : $month - 1, $page->viewData('previous')->month);
                $this->assertSame($month === 12 ? null : $month + 1, $page->viewData('next')?->month);
                $this->assertNull(Cache::get(sprintf('prayer-times.irn.%s.%d.2027-%02d', $slug, $id, $month))['success'] ?? null);
            }
            $return = "$url?year=2027&month=2";
            $this->get("$print&month=3&return_to=".rawurlencode($return))
                ->assertSee('31-03-2027')->assertSee('const returnUrl = "'.$return.'";', false);
            $selection = $this->get("$print&scope=selected&months[]=3&months[]=1&months[]=3&return_to=".rawurlencode($return))
                ->assertOk()->assertSeeInOrder(['31-01-2027', '31-03-2027'])->assertDontSee('01-02-2027')
                ->assertSee('const returnUrl = "'.$return.'";', false);
            $this->assertSame([1, 3], array_keys($selection->viewData('statuses')));
            $annual = $this->get("$print&scope=year&return_to=".rawurlencode($return))->assertOk()
                ->assertSee('const returnUrl = "'.$return.'";', false)->assertSee('break-before: page', false);
            $html = $annual->getContent();
            $this->assertSame(12, substr_count($html, '<section class="prayer-sheet">'));
            $this->assertSame(12, substr_count($html, 'Bønnetider – '.$name));
            $this->assertSame(12, substr_count($html, 'Mihrab Methods 1.40.1'));
            $this->assertSame(365, preg_match_all('/<td>\d{2}-\d{2}-2027<\/td>/', $html));
            $this->assertSame(1, substr_count($html, 'window.print();'));
            $this->assertSame(1, substr_count($html, "addEventListener('afterprint'"));
            $this->get("$url/utskrift?year=2028&scope=year")->assertOk()
                ->assertSee('Januar 2028')->assertSee('Desember 2028')->assertDontSee('Mihrab')->assertDontSee('window.print');
        }
        // Only the individual December and January views are in the IRN refresh window.
        Http::assertSentCount(6);
        Mail::assertNothingSent();
    }

    public function test_incomplete_set_requires_explicit_retry_and_revalidates_every_month(): void
    {
        $this->activateYear();
        Http::fake();
        $url = '/ilseng/bonnetider/utskrift?year=2027&scope=year&return_to='.rawurlencode('/ilseng/bonnetider?year=2027&month=7');
        unlink($this->directory.'/ilseng-2027-02.json');
        file_put_contents($this->directory.'/ilseng-2027-09.json', 'bad');
        $response = $this->get($url)->assertOk()->assertSeeInOrder(['Februar 2027', 'September 2027'])
            ->assertSee('Skriv ut bare tilgjengelige måneder (10)')->assertDontSee('<table', false)
            ->assertDontSee('window.print')->assertDontSee('afterprint');
        $retry = $response->viewData('retryUrl');
        $this->get($retry)->assertOk()->assertSee('window.print();', false)
            ->assertSee('const returnUrl = "/ilseng/bonnetider?year=2027&month=7";', false)
            ->assertDontSee('Februar 2027')->assertDontSee('September 2027');
        unlink($this->directory.'/ilseng-2027-01.active');
        $this->get($retry)->assertSee('Januar 2027')->assertDontSee('window.print');
        Http::assertNothingSent();
    }

    public function test_print_set_chooses_one_source_per_sheet_and_blocks_a_single_minute_conflict(): void
    {
        $this->activateYear();
        $rows = $this->candidate['days'];
        $bad = $rows;
        $bad[30]['isha'] = '17:06';
        Http::fakeSequence()->push($rows)->push($bad);
        $url = '/ilseng/bonnetider/utskrift?year=2027&months[]=2&months[]=1&return_to=%2Fringerike%2Fbonnetider';
        $this->service->refreshMonth(199, 2027, 1);
        $this->get($url)->assertOk()->assertSeeInOrder(['Januar 2027', 'Kilde: IRN', '31-01-2027',
            'Februar 2027', 'Mihrab Methods', '28-02-2027'])
            ->assertSee('const returnUrl = "/ilseng/bonnetider?year=2027&month=1";', false);
        $this->service->refreshMonth(199, 2027, 1);
        $this->get($url)->assertOk()->assertSee('Januar 2027')->assertSee('Sperret')
            ->assertSee('manuell kontroll')->assertDontSee('window.print')->assertDontSee('<table', false);
        Http::assertSentCount(2);
    }

    public function test_january_remains_independent_of_active_annual_markers(): void
    {
        $this->activateYear();
        Carbon::setTestNow(Carbon::parse('2027-02-01 00:00', 'Europe/Oslo'));
        Http::fake();
        $this->get('/ilseng/bonnetider/utskrift?year=2027&scope=year')->assertSee('Januar 2027')
            ->assertSee('Skriv ut bare tilgjengelige måneder (11)')->assertDontSee('window.print');
        Http::assertNothingSent();
    }

    public function test_due_open_reminders_recheck_each_date_and_prison_before_sending(): void
    {
        $this->activateYear();
        Carbon::setTestNow(Carbon::parse('2027-01-31 10:00', 'Europe/Oslo'));
        Http::fake(['*' => Http::response([])]);
        foreach (range(0, 4) as $n) {
            foreach ([146, 199, 153] as $id) {
                foreach ([1, 2] as $month) {
                    $this->service->refreshMonth($id, 2027, $month);
                }
            }
            Carbon::setTestNow(now()->addMinutes(15));
        }
        $keys = ['199-2027-01-31', '199-2027-02-01', '153-2027-02-02'];
        DB::table('external_data_incidents')->insert([
            'service' => 'bonnetid-no', 'affected_keys' => json_encode($keys), 'last_notified_at' => now()->subDays(2),
        ]);
        $this->artisan('external-data:evaluate')->assertSuccessful();
        $this->artisan('external-data:send-failure-digest')->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertDatabaseHas('external_data_checks', [
            'coverage_key' => $keys[1], 'last_success_at' => null, 'failure_count' => 5,
            'description' => 'Bønnetider 199 – 2027-02-01 · Påminnelse undertrykt, komplett Mihrab-reserve.',
        ]);
        $this->withSession(['admin_authenticated' => true])->get('/adm')->assertSee('IRN-påminnelser undertrykt for 8');
        file_put_contents($this->directory.'/kongsvinger-2027-02.json', 'bad');
        app(ExternalDataMonitor::class)->evaluate();
        Mail::assertSent(ExternalDataIncidentMail::class, function ($mail) {
            $this->assertSame('innsatt.no: Påminnelse – bonnetid-no', $mail->build()->subject);
            return $mail->state === 'reminder' && count($mail->coverages) === 7
                && collect($mail->coverages)->every(fn ($row) => str_starts_with($row->coverage_key, '153-2027-02-'));
        });
        Http::assertSentCount(30);
    }

    public function test_scheduled_checks_warn_for_changed_norway_and_corruption_and_keep_working_files_on_timeout(): void
    {
        $this->activateYear();
        $cert = $this->certificate();
        $bad = $cert;
        $bad['norway']['checks'][0]['off'] = 1;
        $bad['norway']['corrections']['sha256'] = str_repeat('0', 64);
        Http::fakeSequence()->push($cert)->push('', 503)->push($bad);
        $this->artisan('prayer:reserve monitor')->assertSuccessful();
        $this->artisan('prayer:reserve monitor')->assertSuccessful();
        Http::assertSentCount(1);
        $success = now()->timestamp;
        Carbon::setTestNow(now()->addWeek());
        $this->artisan('prayer:reserve monitor')->assertSuccessful();
        $this->assertSame($success, app(MihrabCertification::class)->status()['success']);
        $this->assertTrue($this->service->cachedMonth($this->period)['printable']);
        Carbon::setTestNow(now()->addDay());
        unlink($this->directory.'/ringerike-2027-11.json');
        $this->artisan('prayer:reserve monitor')->assertSuccessful();
        app(ExternalDataMonitor::class)->evaluate();
        Mail::assertSent(ExternalDataIncidentMail::class, fn ($mail) => $mail->service === 'mihrab-ringerike');
        Mail::assertSent(ExternalDataIncidentMail::class, fn ($mail) => $mail->service === 'mihrab-methods'
            && str_contains($mail->coverages[0]->description, 'checks.0.off')
            && str_contains($mail->coverages[0]->description, 'corrections.sha256'));
        Http::assertSentCount(3);
    }

    public function test_expiry_warnings_do_not_repeat_daily(): void
    {
        Http::fake(['*' => Http::response($this->certificate())]);
        $expiry = Carbon::parse('2028-01-01 00:00', 'Europe/Oslo');
        foreach ([61 => 0, 60 => 1, 59 => 1, 30 => 2, 7 => 3, 1 => 3, 0 => 4] as $days => $count) {
            Carbon::setTestNow($expiry->copy()->subDays($days));
            $this->artisan('prayer:reserve monitor')->assertSuccessful();
            app(ExternalDataMonitor::class)->evaluate();
            Mail::assertSent(ExternalDataIncidentMail::class, $count);
        }
    }

    public function test_operational_errors_and_bad_markers_are_reported_even_with_no_missing_dates(): void
    {
        $this->activateYear();
        Http::fakeSequence()->push([], 403)->push($this->certificate());
        $this->service->refreshMonth(199, 2027, 1);
        file_put_contents($this->directory.'/mihrab-2027.active', 'wrong');
        $this->assertFalse($this->service->cachedMonth(new PrayerMonth(199, 2027, 2))['printable']);
        $this->assertTrue($this->service->cachedMonth($this->period)['printable']);
        $this->artisan('prayer:reserve monitor')->assertSuccessful();
        app(ExternalDataMonitor::class)->evaluate();
        Mail::assertSent(ExternalDataIncidentMail::class, function ($mail) {
            return $mail->service === 'mihrab-ilseng'
                && collect($mail->coverages)->contains(fn ($row) => str_contains($row->description, 'avvist'))
                && collect($mail->coverages)->contains(fn ($row) => str_contains($row->description, 'godkjenning'));
        });
        Mail::assertNotSent(ExternalDataIncidentMail::class, fn ($mail) => $mail->service === 'bonnetid-no');
    }

    public function test_norway_schema_and_period_changes_block_approval(): void
    {
        $sequence = Http::fakeSequence()->push('invalid')->push(['sweden' => []]);
        foreach (['places', 'checks.0.times', 'checks.0.from', 'checks.0.to', 'corrections.from', 'corrections.to'] as $path) {
            $changed = $this->certificate();
            data_set($changed, 'norway.'.$path, 1);
            $sequence->push($changed);
        }
        $service = app(MihrabCertification::class);
        foreach (range(1, 8) as $attempt) {
            $this->assertNotNull($service->check(true)['error']);
            $this->assertNull($service->status()['success']);
        }
    }
}
