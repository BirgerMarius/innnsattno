<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use App\Mail\ExternalDataSourceFailureMail;
use Tests\TestCase;

class TvGuidePrintTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @dataProvider printRoutes
     */
    public function test_print_page_returns_to_its_prison_after_print_dialog_closes(string $route, string $returnUrl): void
    {
        $this->fakeHttp([
            'tvguide.vg.no/*' => Http::response([], 200),
        ]);

        $this->get($route)
            ->assertOk()
            ->assertSee("window.addEventListener('afterprint'", false)
            ->assertSee('if (!printStarted || returned) return;', false)
            ->assertSee('window.location.replace(returnUrl)', false)
            ->assertSee('const returnUrl = '.json_encode($returnUrl, JSON_UNESCAPED_SLASHES).';', false)
            ->assertSee('window.print()', false)
            ->assertSee('{ once: true }', false)
            ->assertDontSee('site-header__prison-context', false);
    }

    public function printRoutes(): array
    {
        return [
            'Ringerike print page' => ['/ringerike/tv-utskrift', '/tv'],
            'Ilseng print page' => ['/ilseng/tv-utskrift', '/ilseng'],
        ];
    }

    /** @dataProvider printRoutes */
    public function test_only_confirmed_live_premier_league_matches_are_bold(string $route): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-29 08:00:00', 'Europe/Oslo'));
        $prison = str_contains($route, 'ilseng') ? 'ilseng' : 'ringerike';
        $base = [
            'startsAt' => '2026-08-29T18:00:00Z',
            'title' => ['type' => 'sportsTitle', 'title' => 'Premier League'],
            'sportsEvent' => ['name' => 'Hjemmelag - Bortelag'],
            'isLive' => true, 'isRerun' => false,
        ];
        $listings = [
            $base,
            array_replace($base, ['sportsEvent' => ['name' => 'Repriselag - Motstander'], 'isRerun' => true]),
            array_replace($base, ['sportsEvent' => ['name' => '']]),
            array_replace($base, ['sportsEvent' => ['name' => 'Studiolag - Motstander'], 'subtitle' => 'Studio']),
            array_replace($base, ['sportsEvent' => ['name' => 'Ukjentlag - Motstander'], 'isLive' => false]),
            array_replace($base, ['sportsEvent' => ['name' => 'Annetlag - Motstander'], 'title' => ['type' => 'series', 'title' => 'Premier League']]),
            array_replace($base, ['sportsEvent' => ['name' => 'Ligalag - Motstander'], 'title' => ['type' => 'sportsTitle', 'title' => 'Eliteserien']]),
        ];
        $this->primePrintSchedule($prison, now('Europe/Oslo'), [[
            'channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => $listings,
        ]]);
        Http::fake();
        $before = Http::recorded()->count();
        $html = $this->get($route)->assertOk()->getContent();
        $class = $prison.'-tv-print__listing--live-premier-league';
        $this->assertStringContainsString('.'.$class.' {'."\n".'        font-weight: bold;', $html);
        $this->assertSame(1, substr_count($html, '__listing '.$class.'"'));
        $this->assertMatchesRegularExpression('/'.preg_quote($class, '/').'[^>]*>\s*<span[^>]*>20:00<\/span>\s*<span[^>]*>Premier League: Hjemmelag – Bortelag<\/span>/u', $html);
        $this->assertSame($before, Http::recorded()->count());
    }

    public function test_legacy_tv_print_routes_redirect_permanently_to_the_prison_routes_and_keep_safe_return_urls(): void
    {
        $this->get('/print?prison=ilseng&return_to=%2Fadm%3Ftraffic_period%3D1%23mest-brukte-sider')
            ->assertStatus(301)
            ->assertRedirect('/ringerike/tv-utskrift?return_to=%2Fadm%3Ftraffic_period%3D1%23mest-brukte-sider');
        $this->get('/print-ilseng?return_to=%2Filseng%2Fvaer')
            ->assertStatus(301)
            ->assertRedirect('/ilseng/tv-utskrift?return_to=%2Filseng%2Fvaer');
    }

    public function test_legacy_tv_print_routes_discard_unsafe_return_urls(): void
    {
        $this->get('/print?return_to=https%3A%2F%2Fexample.test')
            ->assertStatus(301)
            ->assertRedirect('/ringerike/tv-utskrift');
        $this->get('/print-ilseng?return_to=%2Filseng%2Ftv-utskrift')
            ->assertStatus(301)
            ->assertRedirect('/ilseng/tv-utskrift');
    }

    public function test_shared_layout_marks_prefixed_tv_prints_as_print_links_for_return_context(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));

        $this->assertStringContainsString('[^/]*utskrift', $layout);
    }

    public function test_ilseng_print_keeps_a_valid_explicit_return_url(): void
    {
        $this->fakeHttp([
            'tvguide.vg.no/*' => Http::response([], 200),
        ]);

        $this->get('/ilseng/tv-utskrift?'.http_build_query(['return_to' => '/ilseng/vaer']))
            ->assertOk()
            ->assertSee('const returnUrl = "/ilseng/vaer";', false);
    }

    public function test_ringerike_print_includes_viasat_explore_without_changing_ilseng_channels(): void
    {
        $this->fakeHttp([
            'tvguide.vg.no/*' => Http::response([[
                'channel' => ['name' => 'Viasat Explore', 'slug' => 'viasat-explore'],
                'listings' => [],
            ]], 200),
        ]);

        $this->warmTv(now('Europe/Oslo'));
        $this->warmTv(now('Europe/Oslo'), 1, 'ilseng');

        $this->get('/ringerike/tv-utskrift')
            ->assertOk()
            ->assertSee('Viasat Explore');

        $this->get('/ilseng/tv-utskrift')->assertOk();

        Http::assertSent(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

            if (! isset($query['channels'])) {
                return false;
            }

            $channels = explode(',', $query['channels']);
            $documentaryChannels = array_slice($channels, array_search('national-geographic', $channels), 4);

            return $documentaryChannels === [
                'national-geographic',
                'discovery-channel',
                'viasat-explore',
                'investigation-discovery',
            ];
        });

        Http::assertSent(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

            return isset($query['channels']) && ! str_contains($query['channels'], 'viasat-explore');
        });
    }

    public function test_both_prison_prints_highlight_a_norway_mens_match_on_an_available_channel(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-24 10:00:00', 'Europe/Oslo'));
        $channels = [[
            'channel' => ['name' => 'TV 2 Direkte', 'slug' => 'tv2-direkte'],
            'listings' => [$this->norwayNationsLeagueListing('Norge - Danmark')],
        ]];

        $this->fakeHttp([
            'tvguide.vg.no/*' => Http::response($channels, 200),
            'www.dw.com/graph-api/en/livestream/english' => Http::response($this->dwResponse([]), 200),
        ]);

        $this->warmTv(now('Europe/Oslo'));
        $this->warmTv(now('Europe/Oslo'), 1, 'ilseng');

        $this->get('/ringerike/tv-utskrift')->assertOk()->assertSee('⚽ Norge – Danmark');
        $this->get('/ilseng/tv-utskrift')->assertOk()->assertSee('⚽ Norge – Danmark');

        Http::assertSent(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

            return isset($query['channels']) && in_array('tv2-direkte', explode(',', $query['channels']), true);
        });
    }

    public function test_ringerike_print_inserts_dw_news_after_bbc_without_al_jazeera(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00', 'Europe/Oslo'));

        $this->fakeHttp([
            'tvguide.vg.no/*' => Http::response([
                ['channel' => ['name' => 'BBC World News', 'slug' => 'bbc-world-news'], 'listings' => []],
            ], 200),
            'www.dw.com/graph-api/en/livestream/english' => Http::response($this->dwResponse([
                ['startDate' => '2026-07-15T20:00:00Z', 'program' => ['name' => 'DW News']],
            ]), 200),
        ]);

        $this->warmTv(now('Europe/Oslo'));
        $this->warmTv(now('Europe/Oslo'), 1, 'ilseng');
        app(\App\Services\DwScheduleService::class)->refresh();

        $this->get('/ringerike/tv-utskrift')
            ->assertOk()
            ->assertSeeInOrder(['BBC World News', 'DW News'])
            ->assertDontSee('Al Jazeera English');

        $this->assertNotContains('al-jazeera-english', \App\Services\TvGuideService::channelsForPrison('ringerike'));
    }

    public function test_ringerike_print_still_works_when_dw_is_unavailable_and_ilseng_does_not_request_dw(): void
    {
        $this->fakeHttp([
            'tvguide.vg.no/*' => Http::response([], 200),
            'www.dw.com/graph-api/en/livestream/english' => Http::response([], 503),
        ]);

        $this->warmTv(now('Europe/Oslo'));
        $this->warmTv(now('Europe/Oslo'), 1, 'ilseng');
        app(\App\Services\DwScheduleService::class)->refresh();

        $this->get('/ringerike/tv-utskrift')->assertOk()->assertDontSee('DW News');
        $this->get('/ilseng/tv-utskrift')->assertOk();

        Http::assertSent(fn ($request) => $request->url() === 'https://contentsearch.rikstv.no/1/channel/69/epg/'.now('Europe/Oslo')->format('Y-m-d'));
        Http::assertSent(fn ($request) => $request->url() === 'https://contentsearch.rikstv.no/1/channel/71/epg/'.now('Europe/Oslo')->format('Y-m-d'));
        Http::assertSent(fn ($request) => $request->url() === 'https://www.dw.com/graph-api/en/livestream/english');
    }

    public function test_print_routes_render_when_vg_is_unavailable_and_report_their_own_operations(): void
    {
        Mail::fake();
        config()->set('feedback.notification_email', 'varsling@example.test');
        $this->fakeHttp([
            'tvguide.vg.no/*' => Http::response([], 500),
            'www.dw.com/graph-api/en/livestream/english' => Http::response($this->dwResponse([]), 200),
        ]);

        $this->get('/ringerike/tv-utskrift')->assertOk();
        $this->get('/ilseng/tv-utskrift')->assertOk();

        Mail::assertNothingSent();
    }

    /**
     * @dataProvider printStatusRoutes
     */
    public function test_prints_distinguish_missing_data_fallback_and_already_aired_programmes(string $prison, string $route, string $pastChannel): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-28 14:00:00', 'Europe/Oslo'));
        $this->primePrintSchedule($prison, now('Europe/Oslo'), [
            ['channel' => ['name' => 'TV3', 'slug' => 'tv3'], 'listings' => [], 'programDataStatus' => 'missing'],
            ['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'programDataStatus' => 'fallback', 'listings' => [
                ['startsAt' => '2026-10-28T18:00:00Z', 'title' => ['title' => 'Reservesending']],
            ]],
            ['channel' => ['name' => $pastChannel, 'slug' => 'past-channel'], 'listings' => [
                ['startsAt' => '2026-10-28T08:00:00Z', 'title' => ['title' => 'Tidlig sending']],
            ]],
        ]);

        $this->get($route)->assertOk()
            ->assertSee('Programdata mangler.')
            ->assertDontSee('Viser tidligere hentede programdata som reserve.')
            ->assertSee('Alle dagens programmer er allerede sendt.')
            ->assertSee('19:00')
            ->assertSee('Reservesending');
    }

    public function printStatusRoutes(): array
    {
        return [
            'Ringerike' => ['ringerike', '/ringerike/tv-utskrift', 'NRK1'],
            'Ilseng' => ['ilseng', '/ilseng/tv-utskrift', 'TV6'],
        ];
    }

    /**
     * @dataProvider printTimezoneRoutes
     */
    public function test_prints_convert_vg_utc_times_using_the_listing_timezone(string $prison, string $route, string $now, string $startsAt, string $expectedTime): void
    {
        Carbon::setTestNow(Carbon::parse($now, 'Europe/Oslo'));
        $this->primePrintSchedule($prison, now('Europe/Oslo'), [[
            'channel' => ['name' => 'TV3', 'slug' => 'tv3'],
            'listings' => [['startsAt' => $startsAt, 'title' => ['title' => 'Tidssoneprogram']]],
        ]]);

        $this->get($route)->assertOk()->assertSee($expectedTime)->assertSee('Tidssoneprogram');
    }

    public function printTimezoneRoutes(): array
    {
        return [
            'Ringerike after summer time starts' => ['ringerike', '/ringerike/tv-utskrift', '2026-03-29 10:00:00', '2026-03-29T18:00:00Z', '20:00'],
            'Ilseng after summer time ends' => ['ilseng', '/ilseng/tv-utskrift', '2026-10-25 10:00:00', '2026-10-25T18:00:00Z', '19:00'],
        ];
    }

    public function test_ringerike_print_keeps_problematic_channel_and_programme_text_inside_its_column(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-29 08:00:00', 'Europe/Oslo'));

        $longWord = str_repeat('Programtittelutenmellomrom', 12);
        $longTitle = 'Orkanen Katrina: kampen mot katastrofen med en lang programtittel som skal brytes kontrollert over flere linjer';

        $this->fakeHttp([
            'tvguide.vg.no/*' => Http::response([
                [
                    'channel' => ['name' => 'Kanalnavn med en svært lang beskrivelse som også må holde seg i kolonnen'],
                    'listings' => [
                        ['startsAt' => '2026-08-29T20:00:00Z', 'title' => ['title' => $longTitle]],
                        ['startsAt' => '2026-08-29T21:00:00Z', 'title' => ['title' => $longWord]],
                        ['startsAt' => '2026-08-29T22:00:00Z', 'title' => ['title' => $longTitle]],
                    ],
                ],
            ], 200),
            'www.dw.com/graph-api/en/livestream/english' => Http::response([], 503),
        ]);

        $this->warmTv(now('Europe/Oslo'));
        $this->warmTv(now('Europe/Oslo'), 1, 'ilseng');

        $response = $this->get('/ringerike/tv-utskrift')->assertOk();

        $response
            ->assertSee($longTitle)
            ->assertSee($longWord)
            ->assertSee('ringerike-tv-print__channel')
            ->assertSee('ringerike-tv-print__listing')
            ->assertSee('column-fill: auto', false)
            ->assertSee('display: block', false)
            ->assertSee('break-inside: avoid', false)
            ->assertSee('page-break-inside: avoid', false)
            ->assertSee('break-after: avoid', false)
            ->assertSee('margin: 0.45em 0 0.1em', false)
            ->assertSee('max-width: 100%', false)
            ->assertSee('min-width: 0', false)
            ->assertSee('overflow: hidden', false)
            ->assertSee('white-space: nowrap', false)
            ->assertSee('overflow-wrap: anywhere', false)
            ->assertSee('word-break: break-word', false)
            ->assertSee('line-height: 1.2', false);

        $this->assertSame(3, substr_count($response->getContent(), '<div class="ringerike-tv-print__listing">'));
    }

    /**
     * @dataProvider printRoutes
     */
    public function test_print_pages_show_a_sports_event_name_once_without_losing_the_compact_column_rules(string $route): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-29 08:00:00', 'Europe/Oslo'));
        $eventName = 'Et svært langt hjemmelag med mange ord - Et svært langt bortelag med mange ord';

        $this->fakeHttp([
            'tvguide.vg.no/*' => Http::response([[
                'channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'],
                'listings' => [
                    ['startsAt' => '2026-08-29T20:00:00Z', 'title' => ['title' => 'Premier League'], 'sportsEvent' => ['name' => $eventName]],
                    ['startsAt' => '2026-08-29T21:00:00Z', 'title' => ['title' => 'Premier League: Et svært langt hjemmelag med mange ord – Et svært langt bortelag med mange ord'], 'sportsEvent' => ['name' => $eventName]],
                ],
            ]], 200),
            'www.dw.com/graph-api/en/livestream/english' => Http::response([], 503),
        ]);

        $this->warmTv(now('Europe/Oslo'));
        $this->warmTv(now('Europe/Oslo'), 1, 'ilseng');

        $response = $this->get($route)->assertOk()
            ->assertSee('Premier League: Et svært langt hjemmelag med mange ord – Et svært langt bortelag med mange ord')
            ->assertSee('overflow-wrap: anywhere', false)
            ->assertSee('word-break: break-word', false)
            ->assertSee('column-count: 4', false);

        $this->assertSame(2, substr_count($response->getContent(), 'Et svært langt hjemmelag med mange ord – Et svært langt bortelag med mange ord'));
    }

    public function test_ilseng_print_keeps_problematic_channel_and_programme_text_inside_its_column(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-29 08:00:00', 'Europe/Oslo'));

        $longWord = str_repeat('Programtittelutenmellomrom', 12);
        $longTitle = 'Orkanen Katrina: kampen mot katastrofen med en lang programtittel som skal brytes kontrollert over flere linjer';

        $this->fakeHttp([
            'tvguide.vg.no/*' => Http::response([
                [
                    'channel' => ['name' => 'Kanalnavn med en svært lang beskrivelse som også må holde seg i kolonnen'],
                    'listings' => [
                        ['startsAt' => '2026-08-29T20:00:00Z', 'title' => ['title' => $longTitle]],
                        ['startsAt' => '2026-08-29T21:00:00Z', 'title' => ['title' => $longWord]],
                        ['startsAt' => '2026-08-29T22:00:00Z', 'title' => ['title' => $longTitle]],
                    ],
                ],
            ], 200),
        ]);

        $this->warmTv(now('Europe/Oslo'));
        $this->warmTv(now('Europe/Oslo'), 1, 'ilseng');

        $response = $this->get('/ilseng/tv-utskrift')->assertOk();

        $response
            ->assertSee($longTitle)
            ->assertSee($longWord)
            ->assertSee('ilseng-tv-print__channel')
            ->assertSee('ilseng-tv-print__listing')
            ->assertSee('column-fill: auto', false)
            ->assertSee('display: block', false)
            ->assertSee('break-inside: avoid', false)
            ->assertSee('page-break-inside: avoid', false)
            ->assertSee('break-after: avoid', false)
            ->assertSee('margin: 0.45em 0 0.1em', false)
            ->assertSee('max-width: 100%', false)
            ->assertSee('min-width: 0', false)
            ->assertSee('overflow: hidden', false)
            ->assertSee('white-space: nowrap', false)
            ->assertSee('overflow-wrap: anywhere', false)
            ->assertSee('word-break: break-word', false)
            ->assertSee('line-height: 1.2', false);

        $this->assertSame(3, substr_count($response->getContent(), '<div class="ilseng-tv-print__listing">'));
    }

    /**
     * @dataProvider printLayoutSources
     */
    public function test_print_layout_keeps_only_individual_programmes_together_in_columns(string $view): void
    {
        $template = file_get_contents(resource_path("views/{$view}.blade.php"));

        $this->assertStringContainsString('column-count: 4;', $template);
        $this->assertStringContainsString('column-width: auto;', $template);
        $this->assertStringContainsString('column-fill: auto;', $template);
        $this->assertStringContainsString('box-sizing: border-box;', $template);
        $this->assertStringContainsString('width: 100%;', $template);
        $this->assertStringContainsString('break-after: avoid;', $template);
        $this->assertStringContainsString('break-inside: avoid;', $template);
        $this->assertStringContainsString('page-break-inside: avoid;', $template);
        $this->assertStringContainsString('overflow-wrap: anywhere;', $template);
        $this->assertStringContainsString('white-space: nowrap;', $template);
        $this->assertStringNotContainsString('grid-template-columns:', $template);
        $this->assertStringNotContainsString("overflow: hidden;\n        break-inside: avoid;", $template);
        $this->assertStringNotContainsString("</section>\n        <br />", $template);
    }

    public function printLayoutSources(): array
    {
        return [
            'Ringerike' => ['pdf'],
            'Ilseng' => ['pdf-ilseng'],
        ];
    }

    /**
     * @dataProvider printRoutes
     */
    public function test_print_layout_renders_mixed_channel_lengths_without_reintroducing_grid_rows(string $route): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-29 08:00:00', 'Europe/Oslo'));

        $longWord = str_repeat('Ekstraordinærtlangprogramtittel', 10);
        $listings = array_map(fn (int $hour) => [
            'startsAt' => sprintf('2026-08-29T%02d:00:00Z', $hour),
            'title' => ['title' => 'Kort program'],
        ], range(10, 21));

        $channels = [
            ['channel' => ['name' => 'Kanal med mange korte programmer'], 'listings' => $listings],
            ['channel' => ['name' => 'Kanalnavn med en lang forklarende beskrivelse'], 'listings' => [
                ['startsAt' => '2026-08-29T22:00:00Z', 'title' => ['title' => $longWord]],
            ]],
            ['channel' => ['name' => 'Kanal med få programmer'], 'listings' => [
                ['startsAt' => '2026-08-29T23:00:00Z', 'title' => ['title' => 'Siste program']],
            ]],
        ];

        $this->fakeHttp([
            'tvguide.vg.no/*' => Http::response($channels, 200),
            'www.dw.com/graph-api/en/livestream/english' => Http::response([], 503),
        ]);

        $this->warmTv(now('Europe/Oslo'));
        $this->warmTv(now('Europe/Oslo'), 1, 'ilseng');

        $response = $this->get($route)->assertOk();

        $response
            ->assertSee('Kort program')
            ->assertSee($longWord)
            ->assertSee('Kanal med få programmer')
            ->assertSee('column-fill: auto', false)
            ->assertDontSee('grid-template-columns:', false);

        $this->assertSame(14, substr_count($response->getContent(), '__listing">'));
    }

    /**
     * @dataProvider printRoutes
     */
    public function test_print_layout_gives_late_page_channels_the_full_column_width(string $route): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-29 08:00:00', 'Europe/Oslo'));

        $longTitle = 'En lang programtittel som må brytes over flere linjer uten at Nickelodeon, DR1 eller MTV blir en smal restkolonne';
        $channels = array_map(fn (string $name) => [
            'channel' => ['name' => $name],
            'listings' => [
                ['startsAt' => '2026-08-29T20:00:00Z', 'title' => ['title' => $longTitle]],
                ['startsAt' => '2026-08-29T21:00:00Z', 'title' => ['title' => str_repeat('Sværtlangtprogramnavn', 8)]],
            ],
        ], ['Nickelodeon', 'DR1', 'MTV']);

        $this->fakeHttp([
            'tvguide.vg.no/*' => Http::response($channels, 200),
            'www.dw.com/graph-api/en/livestream/english' => Http::response([], 503),
        ]);

        $this->warmTv(now('Europe/Oslo'));
        $this->warmTv(now('Europe/Oslo'), 1, 'ilseng');

        $response = $this->get($route)->assertOk();

        $response
            ->assertSee('Nickelodeon')
            ->assertSee('DR1')
            ->assertSee('MTV')
            ->assertSee($longTitle)
            ->assertSee('column-count: 4', false)
            ->assertSee('column-width: auto', false)
            ->assertSee('width: 100%', false)
            ->assertSee('box-sizing: border-box', false)
            ->assertSee('overflow-wrap: anywhere', false)
            ->assertSee('overflow: hidden', false);

        $this->assertSame(6, substr_count($response->getContent(), '__listing">'));
    }

    private function dwResponse(array $slots): array
    {
        return [
            'data' => [
                'livestreamChannels' => [[
                    'nextTimeSlots' => $slots,
                ]],
            ],
        ];
    }

    private function primePrintSchedule(string $prison, Carbon $date, array $schedule): void
    {
        $channels = $prison === 'ilseng'
            ? \App\Services\TvGuideService::ilsengChannels()
            : \App\Services\TvGuideService::ringerikeChannels();
        $identity = $date->copy()->setTimezone('Europe/Oslo')->format('Y-m-d').'|Europe/Oslo|'.$prison.'|'.implode(',', $channels);
        $suffix = $date->copy()->setTimezone('Europe/Oslo')->format('Y-m-d').'.'.sha1($identity);
        Cache::forever('tv-guide-vg.stale.'.$suffix, $schedule);
        Cache::put('tv-guide-vg.fresh.'.$suffix, $schedule, now()->addHour());
        Cache::forever('tv-guide-vg.updated.'.$suffix, now()->subHour()->toIso8601String());
    }

    private function fakeHttp(array $responses): void
    {
        // Print fixtures intentionally omit channels; keep their reserve
        // probes local instead of allowing an unmatched request to leave tests.
        $responses['contentsearch.rikstv.no/*'] = Http::response([]);
        Http::fake($responses);
    }

    private function norwayNationsLeagueListing(string $eventName): array
    {
        return [
            'id' => 492289320,
            'title' => ['id' => 572756, 'type' => 'sportsTitle', 'title' => 'UEFA Nations League', 'slug' => 'uefa-nations-league'],
            'sportsEvent' => ['id' => 771259, 'name' => $eventName],
            'startsAt' => '2026-09-24T18:35:00+00:00',
            'endsAt' => '2026-09-24T20:45:00+00:00',
            'isLive' => false,
            'isRerun' => false,
        ];
    }
}
