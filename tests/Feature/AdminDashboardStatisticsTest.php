<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use App\Services\PlannedSiteChangesService;
use Tests\TestCase;

class AdminDashboardStatisticsTest extends TestCase
{
    use RefreshDatabase;

    private $summaryPath;
    private array $originalThemeConfig;
    private array $originalMourningConfig;
    private array $originalPrisonsConfig;

    protected function setUp(): void
    {
        parent::setUp();
        $this->summaryPath = storage_path('framework/testing/admin-summary-' . uniqid() . '.json');
        $this->originalThemeConfig = config('front_page_themes');
        $this->originalMourningConfig = config('mourning_flag');
        $this->originalPrisonsConfig = config('prisons');
        config()->set('admin.statistics_summary_path', $this->summaryPath);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        config(['front_page_themes' => $this->originalThemeConfig]);
        config(['mourning_flag' => $this->originalMourningConfig]);
        config(['prisons' => $this->originalPrisonsConfig]);
        @unlink($this->summaryPath);
        parent::tearDown();
    }

    public function testDashboardShowsValidatedStatisticsSummary()
    {
        $this->writeSummary();

        $response = $this->withSession(['admin_authenticated' => true])->get('/adm');

        $response->assertOk();
        $response->assertSee('Sidevisninger 04.08.2026');
        $response->assertSee('1 234');
        $response->assertSee('Unike besøkende 04.08.2026');
        $response->assertSee('321');
        $response->assertSee('8 765');
        $response->assertSee('12 345');
        $response->assertSee('/nyheter');
        $response->assertSee('04.08.2026 12:15');
        $response->assertSee('TESTDATA – ikke produksjonstall');
    }

    public function test_dashboard_shows_active_vg_channel_issue_with_shared_prison_context(): void
    {
        Carbon::setTestNow('2026-10-28 15:00:00 Europe/Oslo');
        DB::table('external_data_checks')->insert([
            'service' => 'tv-guide-vg-channel', 'coverage_key' => '2026-10-28|tv3-plus', 'datatype' => 'tv',
            'description' => 'VG TV-guide tv3', 'essential' => true, 'usable' => true,
            'last_success_at' => null, 'last_check_at' => '2026-10-28 14:20:00', 'first_failure_at' => '2026-10-28 13:10:00',
            'active_until' => '2026-10-28 23:59:59', 'failure_count' => 3,
            'last_error' => 'VG mangler programdata; Strim leverer reserve.', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withSession(['admin_authenticated' => true])->get('/adm')->assertOk()
            ->assertSee('Dagens TV-program')->assertSee('TV3+')->assertSee('tv3-plus')
            ->assertSee('VG mangler programdata for 1 kanal. Reserveløsningen leverer programmer for alle disse.')
            ->assertSee('Ringerike fengsel, Ilseng fengsel')->assertSee('Programmer tilgjengelige fra Strim')
            ->assertSee('Tid siden oppdaget')->assertSee('1 t 10 min');
    }

    public function test_dashboard_separates_today_upcoming_and_historical_tv_program_dates(): void
    {
        Carbon::setTestNow('2026-10-28 15:00:00 Europe/Oslo');
        foreach ([
            ['2026-10-27', 'tv3', 'VG mangler programdata; tidligere lokal cache vises.'],
            ['2026-10-28', 'tv3-plus', 'VG mangler programdata; ingen brukbar reserve.'],
            ['2026-10-29', 'tv6', 'VG mangler programdata; Strim leverer reserve.'],
        ] as [$date, $channel, $error]) {
            DB::table('external_data_checks')->insert([
                'service' => 'tv-guide-vg-channel', 'coverage_key' => $date.'|'.$channel, 'datatype' => 'tv',
                'description' => 'VG TV-guide '.$channel, 'essential' => true, 'usable' => $channel !== 'tv3-plus',
                'last_success_at' => null, 'last_check_at' => $date.' 14:20:00', 'first_failure_at' => $date.' 13:10:00',
                'active_until' => $date.' 23:59:59', 'failure_count' => 3, 'last_error' => $error,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->withSession(['admin_authenticated' => true])->get('/adm')->assertOk()
            ->assertSee('1 kanal mangler programdata også etter forsøk på reserve.')
            ->assertSee('Programdata mangler')
            ->assertSee('Kommende programdatoer')->assertSee('29.10.2026')
            ->assertSee('Tidligere programdatoer (1 hendelse)')->assertSee('Historiske hendelser')
            ->assertSee('Bruker tidligere hentede programmer for samme dato')
            ->assertSee('Historisk');
    }

    public function test_dashboard_shows_read_only_external_data_statuses_with_fixed_time(): void
    {
        Carbon::setTestNow('2026-11-10 12:00:00 Europe/Oslo');
        Http::fake();
        config()->set('prisons.all.ilseng.features.prayer', false);

        $this->externalCheck('met-weather', 'ringerike', true, true, '2026-11-10 10:00:00', '2026-11-10 10:00:00');
        $this->externalCheck('local-news-ringerike-source-0', 'front-page-news-ringerike-source-0', false, true, '2026-11-10 10:05:00', '2026-11-10 09:00:00');
        $this->externalCheck('met-weather', 'kongsvinger', false, false, '2026-11-10 10:10:00', null);

        $this->withSession(['admin_authenticated' => true])->get('/adm')->assertOk()
            ->assertSee('Kildekontroller og brukbare data')
            ->assertSee('10.11.2026 10:00')
            ->assertSee('Kilden svarer')
            ->assertSee('Brukbare reservedata')
            ->assertSee('Data mangler')
            ->assertSee('Ikke registrert')
            ->assertSee('Deaktivert')
            ->assertSee('Scheduler hvert 5. minutt; kilde hentes ved behov.');

        Http::assertNothingSent();
    }

    public function testDashboardShowsFallbackWhenSummaryIsMissingOrInvalid()
    {
        $admin = $this->withSession(['admin_authenticated' => true]);
        $admin->get('/adm')->assertOk()->assertSee('Statistikk er ikke tilgjengelig akkurat nå');

        file_put_contents($this->summaryPath, '{ikke gyldig json');
        $admin->get('/adm')->assertOk()->assertSee('Statistikk er ikke tilgjengelig akkurat nå');
    }

    public function testDashboardShowsPlannedChangesInNorwegianDateOrder(): void
    {
        Carbon::setTestNow('2026-09-08 12:00:00 Europe/Oslo');
        config([
            'mourning_flag.enabled' => true,
            'mourning_flag.from' => '2026-08-28',
            'mourning_flag.until' => '2026-09-09',
            'mourning_flag.funeral_date' => '2026-09-09',
            'front_page_themes.active' => null,
        ]);

        $response = $this->withSession(['admin_authenticated' => true])->get('/adm');

        $response->assertOk()->assertSee('Planlagte endringer')
            ->assertSeeInOrder(['09.09.2026', 'Sørgeboksen bytter til gravferdsvisning', 'I morgen', '10.09.2026', 'Sørgeboksen fjernes', 'Om 2 dager', '16.09.2026', 'Tidlig høst → Høst', 'Om 8 dager'])
            ->assertSee('Grafisk tema endres');
    }

    public function testDashboardListsRecommendationAndCalendarReturn(): void
    {
        Carbon::setTestNow('2026-12-19 12:00:00 Europe/Oslo');
        $this->withSession(['admin_authenticated' => true])->get('/adm?planned_changes_display=all')
            ->assertOk()
            ->assertSeeInOrder(['01.01.2027', 'Kalenderknappen flyttes tilbake', '04.01.2027', 'Anbefalingen vises', 'Tillit er beredskap', '19.01.2027', 'Anbefalingen skjules', 'Tillit er beredskap']);
    }

    public function testDashboardShowsOnlyTenPlannedChangesUntilExpanded(): void
    {
        Carbon::setTestNow('2026-09-08 12:00:00 Europe/Oslo');
        config(['front_page_themes.active' => null, 'mourning_flag.enabled' => false]);

        $admin = $this->withSession(['admin_authenticated' => true]);
        $response = $admin->get('/adm');

        $response
            ->assertOk()
            ->assertSee('Vis flere planlagte endringer')
            ->assertDontSee('29.09.2026');
        $this->assertSame(10, substr_count($response->getContent(), '<li class="admin-planned-change">'));

        $admin->get('/adm?planned_changes_display=all')
            ->assertOk()
            ->assertSee('29.09.2026')
            ->assertSee('Vis færre');

        $admin->get('/adm')
            ->assertOk()
            ->assertDontSee('29.09.2026');

        $admin->get('/adm?planned_changes=all&planned_changes_display=all')
            ->assertOk()
            ->assertSee('29.12.2026')
            ->assertSee('Vis kun neste 100 dager');
    }

    public function testDashboardHidesPlannedChangesExpansionWhenThereAreTenOrFewerEvents(): void
    {
        $this->mock(PlannedSiteChangesService::class, function ($mock) {
            $mock->shouldReceive('upcoming')->once()->andReturn([
                ['date' => CarbonImmutable::parse('2026-01-02 00:00:00', 'Europe/Oslo'), 'title' => 'Første endring', 'description' => 'Beskrivelse', 'type' => 'test'],
                ['date' => CarbonImmutable::parse('2026-01-03 00:00:00', 'Europe/Oslo'), 'title' => 'Andre endring', 'description' => 'Beskrivelse', 'type' => 'test'],
            ]);
            $mock->shouldReceive('manualTheme')->once()->andReturn(null);
        });

        $this->withSession(['admin_authenticated' => true])->get('/adm')
            ->assertOk()
            ->assertSee('Første endring')
            ->assertSee('Andre endring')
            ->assertDontSee('Vis flere planlagte endringer')
            ->assertDontSee('Vis færre');
    }

    public function testDashboardShowsPlannedDailyWordAsALinkToItsPrintPage(): void
    {
        Carbon::setTestNow('2026-01-01 12:00:00 Europe/Oslo');
        config(['front_page_themes.active' => null, 'mourning_flag.enabled' => false]);

        $word = app(\App\Services\DailyWordService::class)->forDate(Carbon::parse('2026-01-02', 'Europe/Oslo'));

        $this->withSession(['admin_authenticated' => true])->get('/adm')
            ->assertOk()
            ->assertSee('02.01.2026 00:00')
            ->assertSee('Dagens ord')
            ->assertSee($word['message'])
            ->assertSee(route('daily-word.print', ['word' => $word['id']]), false);
    }

    public function testDashboardShowsCompactPreviewsForClockChangesAndHiddenElements(): void
    {
        Carbon::setTestNow('2026-10-23 12:00:00 Europe/Oslo');
        config(['front_page_themes.active' => null, 'mourning_flag.enabled' => false]);

        $this->withSession(['admin_authenticated' => true])->get('/adm')
            ->assertOk()
            ->assertSee('25.10.2026 13:00')
            ->assertSee('clock-change-reminder--compact', false)
            ->assertSee('Husk å stille klokken tilbake')
            ->assertSee('03:00 → 02:00')
            ->assertSee('Skjules');
    }

    public function testDashboardUsesTheExistingThemePreviewAsAClickableThumbnail(): void
    {
        Carbon::setTestNow('2026-09-08 12:00:00 Europe/Oslo');
        config(['front_page_themes.active' => null, 'mourning_flag.enabled' => false]);

        $this->withSession(['admin_authenticated' => true])->get('/adm')
            ->assertOk()
            ->assertSee('admin-theme-thumbnail', false)
            ->assertSee(route('admin.design-test.preview', 'host'), false)
            ->assertSee('/img/theme-previews/host.png', false)
            ->assertSee('loading="lazy"', false);
    }

    public function testDashboardExplainsWhenAutomaticThemesAreManuallyPaused(): void
    {
        config(['front_page_themes.active' => 'jul']);

        $this->withSession(['admin_authenticated' => true])->get('/adm')
            ->assertOk()
            ->assertSee('Automatisk temabytte er satt på pause – manuelt tema: Jul');
    }

    public function testDashboardShowsHumanTrafficSchemaVersionThree()
    {
        $this->writeSummary([
            'schema_version' => 3,
            'periods' => $this->humanPeriods(),
            'top_pages' => $this->topPages(),
        ]);

        $response = $this->withSession(['admin_authenticated' => true])->get('/adm?traffic_period=30');

        $response->assertOk();
        $response->assertSee('Antatt menneskelig trafikk');
        $response->assertSee('3 000');
        $response->assertSee('Anslåtte menneskelige besøksøkter');
        $response->assertSee('Datakvalitet: under innkjøring');
        $response->assertSee('Kjent automatisert/teknisk trafikk');
        $response->assertSee('Uklassifisert trafikk');
        $response->assertSee('Mest brukte faktiske sider og funksjoner');
        $response->assertSee('Unike besøksnettverk');
    }

    public function testDashboardShowsCurrentMethodologyDetailsWithoutIpAddresses()
    {
        $this->writeSummary([
            'schema_version' => 4,
            'periods' => $this->currentPeriods(),
            'top_pages' => $this->topPages(),
            'daily' => [],
        ]);

        $response = $this->withSession(['admin_authenticated' => true])->get('/adm?traffic_period=1');

        $response->assertOk()->assertSee('Forsidevisninger')->assertSee('Funksjoner og utskrifter')
            ->assertSee('TV-utskrifter')->assertSee('Unike besøksnettverk')
            ->assertSee('En utskriftsvisning betyr')->assertSee('1 av 1 dager med faktisk logggrunnlag')
            ->assertDontSee('203.0.113.42');
    }

    public function testReaderAcceptsActualSchemaSixGeneratorOutputWithPrefixedTvPrint(): void
    {
        $process = new Process([
            'python3', base_path('tests/fixtures/generate_admin_statistics_reader_fixture.py'), base_path(), $this->summaryPath,
        ]);
        $process->mustRun();

        $summary = app(\App\Services\AdminStatisticsSummary::class)->read();

        $this->assertNotNull($summary);
        $this->assertTrue($summary['current_methodology']);
        $this->assertSame(30, $summary['periods']['30']['print_pageviews']);
        $this->assertSame(30, $summary['periods']['30']['features'][1]['print_pageviews']);
    }

    public function testReadAcceptsCompleteSchemaFourReportWithClassifierVersionFive(): void
    {
        $this->writeSummary([
            'schema_version' => 4,
            'periods' => $this->currentPeriods([5]),
            'top_pages' => $this->topPages(),
            'daily' => [],
        ]);

        $summary = app(\App\Services\AdminStatisticsSummary::class)->read();

        $this->assertNotNull($summary);
        $this->assertSame([5], $summary['periods']['1']['coverage']['classifier_versions']);
    }

    public function testReadStillAcceptsSchemaFourReportWithClassifierVersionFour(): void
    {
        $this->writeSummary([
            'schema_version' => 4,
            'periods' => $this->currentPeriods([4]),
            'top_pages' => $this->topPages(),
            'daily' => [],
        ]);

        $this->assertNotNull(app(\App\Services\AdminStatisticsSummary::class)->read());
    }

    public function testReadAcceptsSchemaFourReportWithClassifierVersionSix(): void
    {
        $this->writeSummary([
            'schema_version' => 4,
            'periods' => $this->currentPeriods([6]),
            'top_pages' => $this->topPages(),
            'daily' => [],
        ]);

        $this->assertNotNull(app(\App\Services\AdminStatisticsSummary::class)->read());
    }

    public function testReadAcceptsSchemaFourReportWithClassifierVersionSeven(): void
    {
        $this->writeSummary([
            'schema_version' => 4,
            'periods' => $this->currentPeriods([7]),
            'top_pages' => $this->topPages(),
            'daily' => [],
        ]);

        $this->assertNotNull(app(\App\Services\AdminStatisticsSummary::class)->read());
    }

    public function testReadAcceptsSchemaFourReportWithClassifierVersionEight(): void
    {
        $this->writeSummary([
            'schema_version' => 4,
            'periods' => $this->currentPeriods([8]),
            'top_pages' => $this->topPages(),
            'daily' => [],
        ]);

        $this->assertNotNull(app(\App\Services\AdminStatisticsSummary::class)->read());
    }

    public function testReadAcceptsSchemaFourCoverageWithClassifierVersionsFourAndFive(): void
    {
        $this->writeSummary([
            'schema_version' => 4,
            'periods' => $this->currentPeriods([4, 5]),
            'top_pages' => $this->topPages(),
            'daily' => [],
        ]);

        $summary = app(\App\Services\AdminStatisticsSummary::class)->read();

        $this->assertNotNull($summary);
        $this->assertSame([4, 5], $summary['periods']['7']['coverage']['classifier_versions']);
    }

    public function testReadRejectsInvalidOrUnknownSchemaFourClassifierVersions(): void
    {
        // v9 is the active production classifier and is covered by the
        // acceptance test above. Keep this test focused on genuinely unknown
        // versions and invalid JSON types.
        foreach ([[3], [10], ['5'], [5.5]] as $versions) {
            $this->writeSummary([
                'schema_version' => 4,
                'periods' => $this->currentPeriods($versions),
                'top_pages' => $this->topPages(),
                'daily' => [],
            ]);

            $this->assertNull(app(\App\Services\AdminStatisticsSummary::class)->read());
        }
    }

    public function testDashboardRejectsInvalidHumanTrafficSchemaVersionThree()
    {
        $periods = $this->humanPeriods();
        $periods['7']['traffic_quality']['raw_requests'] = 1;
        $this->writeSummary(['schema_version' => 3, 'periods' => $periods]);

        $this->withSession(['admin_authenticated' => true])->get('/adm')
            ->assertOk()->assertSee('Statistikk er ikke tilgjengelig akkurat nå');
    }

    public function testDashboardRejectsCurrentMethodologyWhenPrintTotalsDoNotMatchFeatures()
    {
        $periods = $this->currentPeriods();
        $periods['7']['print_pageviews']++;
        $this->writeSummary(['schema_version' => 4, 'periods' => $periods, 'top_pages' => $this->topPages()]);

        $this->withSession(['admin_authenticated' => true])->get('/adm')
            ->assertOk()->assertSee('Statistikk er ikke tilgjengelig akkurat nå');
    }

    public function testDashboardRejectsCurrentMethodologyWhenCategoryNetworksExceedPeriodTotal()
    {
        $periods = $this->currentPeriods();
        $periods['7']['features'][0]['unique_networks'] = $periods['7']['suspected_visitors'] + 1;
        $this->writeSummary(['schema_version' => 4, 'periods' => $periods, 'top_pages' => $this->topPages()]);

        $this->withSession(['admin_authenticated' => true])->get('/adm')
            ->assertOk()->assertSee('Statistikk er ikke tilgjengelig akkurat nå');
    }

    public function testDashboardShowsSelectedValidDateBeforePeriod()
    {
        $this->writeSummary(['schema_version' => 3, 'periods' => $this->humanPeriods(), 'top_pages' => $this->topPages(), 'daily' => $this->dailyStatistics()]);

        $this->withSession(['admin_authenticated' => true])->get('/adm?traffic_date=2026-08-03&traffic_period=30')
            ->assertOk()->assertSee('Dato 03.08.2026')->assertSee('42')->assertSee('Bønnetider Ilseng');
    }

    public function testDashboardRejectsInvalidSelectedDate()
    {
        $this->writeSummary(['schema_version' => 3, 'periods' => $this->humanPeriods(), 'daily' => $this->dailyStatistics()]);

        $this->withSession(['admin_authenticated' => true])->get('/adm?traffic_date=2026-02-30')
            ->assertOk()->assertSee('Ugyldig dato. Velg en gyldig kalenderdato.');
    }

    public function testDashboardShowsNoDataForValidDateOutsideSummary()
    {
        $this->writeSummary(['schema_version' => 3, 'periods' => $this->humanPeriods(), 'daily' => $this->dailyStatistics()]);

        $this->withSession(['admin_authenticated' => true])->get('/adm?traffic_date=2030-01-01')
            ->assertOk()->assertSee('Ingen data for 01.01.2030.');
    }

    public function testDashboardNeverExposesIpAddressesFromSummary()
    {
        $this->writeSummary([
            'unexpected_ip' => '203.0.113.42',
            'last_7_days' => [
                'from' => '2026-07-29', 'to' => '2026-08-04',
                'pageviews' => 8765, 'requests' => 12345,
                'top_page' => ['path' => '/server/203.0.113.42', 'pageviews' => 456],
            ],
        ]);

        $response = $this->withSession(['admin_authenticated' => true])->get('/adm');

        $response->assertOk();
        $response->assertSee('Statistikk er ikke tilgjengelig akkurat nå');
        $response->assertDontSee('203.0.113.42');
    }

    public function testDashboardShowsTopPagesForSelectedPeriod()
    {
        $this->writeSummary([
            'schema_version' => 2,
            'top_pages' => $this->topPages(),
        ]);

        $response = $this->withSession(['admin_authenticated' => true])->get('/adm?traffic_period=30');

        $response->assertOk();
        $response->assertSee('Mest brukte faktiske sider og funksjoner');
        $response->assertSee('Bønnetider Ilseng');
        $response->assertSee('href="' . url('/bonnetider-ilseng') . '"', false);
        $response->assertSee('3 000');
        $response->assertSee('42');
        $response->assertSee('flere brukere kan dele samme offentlige IP');
        $response->assertSee('traffic_period=30', false);
        $response->assertSee('Side 11');
    }

    public function testDashboardRejectsUnsortedOrIpContainingRankings()
    {
        $periods = $this->topPages();
        $periods['7']['pages'][] = ['name' => 'Ugyldig', 'path' => '/server/203.0.113.5', 'pageviews' => 4000, 'unique_visitors' => 1];
        $this->writeSummary(['schema_version' => 2, 'top_pages' => $periods]);

        $response = $this->withSession(['admin_authenticated' => true])->get('/adm');
        $response->assertOk()->assertSee('Alle sider er ikke tilgjengelige ennå')->assertDontSee('203.0.113.5');
    }

    public function testAllThreeTrafficPeriodsStillWork()
    {
        $this->writeSummary(['schema_version' => 2, 'top_pages' => $this->topPages()]);
        foreach (['1' => '100', '7' => '700', '30' => '3 000'] as $period => $views) {
            $this->withSession(['admin_authenticated' => true])
                ->get('/adm?traffic_period=' . $period)
                ->assertOk()->assertSee($views)->assertSee('aria-current="true"', false);
        }
    }

    private function writeSummary(array $overrides = []): void
    {
        $summary = [
            'schema_version' => 1,
            'generated_at' => '2026-08-04T12:15:00+00:00',
            'test_data' => true,
            'latest_day' => ['date' => '2026-08-04', 'pageviews' => 1234, 'unique_visitors' => 321],
            'last_7_days' => [
                'from' => '2026-07-29', 'to' => '2026-08-04',
                'pageviews' => 8765, 'requests' => 12345,
                'top_page' => ['path' => '/nyheter', 'pageviews' => 456],
            ],
        ];
        $summary = array_replace($summary, $overrides);
        file_put_contents($this->summaryPath, json_encode($summary));
    }

    private function topPages(): array
    {
        $periods = [];
        foreach ([1, 7, 30] as $days) {
            $periods[(string) $days] = [
                'from' => $days === 1 ? '2026-08-04' : ($days === 7 ? '2026-07-29' : '2026-07-06'),
                'to' => '2026-08-04',
                'pages' => array_merge([[
                    'name' => 'Bønnetider Ilseng', 'path' => '/bonnetider-ilseng',
                    'pageviews' => $days === 30 ? 3000 : ($days === 7 ? 700 : 100), 'unique_visitors' => 42,
                ]], array_map(function ($number) {
                    return ['name' => 'Side ' . $number, 'path' => sprintf('/side-%02d', $number),
                        'pageviews' => 90 - $number, 'unique_visitors' => 20 - $number];
                }, range(1, 11))),
            ];
        }
        return $periods;
    }

    private function humanPeriods(): array
    {
        $periods = [];
        foreach ([1, 7, 30] as $days) {
            $periods[(string) $days] = [
                'from' => $days === 1 ? '2026-08-04' : ($days === 7 ? '2026-07-29' : '2026-07-06'),
                'to' => '2026-08-04', 'suspected_human_pageviews' => $days * 100,
                'suspected_visitors' => $days * 10, 'sessions' => $days * 12,
                'print_pageviews' => 3, 'traffic_quality' => [
                    'raw_requests' => $days * 200, 'known_automated_technical_requests' => $days * 60,
                    'known_bot' => $days * 20, 'monitoring' => $days * 10,
                    'scanner' => $days * 30, 'other' => $days * 40, 'excluded' => 0, 'single_page_candidates' => $days * 5,
                ],
            ];
        }
        return $periods;
    }

    private function externalCheck(string $service, string $key, bool $success, bool $usable, string $attempt, ?string $lastSuccess): void
    {
        DB::table('external_data_checks')->insert([
            'service' => $service, 'coverage_key' => $key, 'datatype' => 'weather', 'description' => $service,
            'essential' => false, 'usable' => $usable, 'last_success_at' => $lastSuccess, 'last_check_at' => $attempt,
            'first_failure_at' => $success ? null : $attempt, 'active_until' => null,
            'failure_count' => $success ? 0 : 1, 'last_error' => $success ? null : 'Kontroll feilet.',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function dailyStatistics(): array
    {
        $periods = $this->humanPeriods();
        $entry = $periods['1'];
        $entry['from'] = '2026-08-03';
        $entry['to'] = '2026-08-03';
        $entry['suspected_human_pageviews'] = 42;
        $entry['pages'] = $this->topPages()['1']['pages'];

        return ['2026-08-03' => $entry];
    }

    private function currentPeriods(array $classifierVersions = [4]): array
    {
        $periods = $this->humanPeriods();
        foreach ($periods as $days => &$period) {
            $from = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $period['from']);
            $to = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $period['to']);
            $dates = [];
            for ($date = $from->copy(); $date->lte($to); $date->addDay()) {
                $dates[] = $date->format('Y-m-d');
            }
            $period['coverage'] = ['available_dates' => $dates, 'covered_days' => count($dates),
                'expected_days' => count($dates), 'complete' => true, 'classifier_versions' => $classifierVersions];
            $period['features'] = [
                ['name' => 'Forside', 'pageviews' => 12, 'unique_networks' => 4, 'print_pageviews' => 0],
                ['name' => 'TV-utskrifter', 'pageviews' => 3, 'unique_networks' => 2, 'print_pageviews' => 3],
            ];
            $period['comparison'] = null;
        }
        unset($period);

        return $periods;
    }
}
