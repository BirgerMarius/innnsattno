<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WeeklyFootballTvTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-10-12 12:00:00', 'Europe/Oslo'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_late_week_print_keeps_all_of_today_and_next_week_is_complete(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-17 23:30:00', 'Europe/Oslo'));
        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $listings = match ($query['date'] ?? '') {
                '2026-10-16' => [$this->listing('Premier League', 'Gammel - Kamp', '2026-10-16T10:00:00Z', 201)],
                '2026-10-17' => [$this->listing('Premier League', 'Dagens - Kamp', '2026-10-17T10:00:00Z', 202)],
                '2026-10-18' => [$this->listing('Premier League', 'Søndag - Kamp', '2026-10-18T10:00:00Z', 203)],
                '2026-10-19' => [$this->listing('Premier League', 'Neste - Mandag', '2026-10-19T10:00:00Z', 204)],
                default => [],
            };
            return Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => $listings]]);
        });
        $this->warmTv(Carbon::parse('2026-10-16', 'Europe/Oslo'), 11, 'ilseng');
        foreach (['/ilseng/ukens-fotball-pa-tv', '/ilseng/ukens-fotball-pa-tv/utskrift'] as $url) {
            $this->get($url)->assertOk()->assertSee('Dagens')->assertSee('Søndag')->assertDontSee('Gammel');
        }
        $this->get('/ilseng/ukens-fotball-pa-tv?uke=neste&utvalg=utvidet')->assertOk()
            ->assertSee('/ilseng/ukens-fotball-pa-tv/utskrift?uke=neste&amp;utvalg=utvidet', false);
        $this->get('/ilseng/ukens-fotball-pa-tv/utskrift?uke=neste&utvalg=utvidet')->assertOk()
            ->assertSee('Neste')->assertSee('Mandag 19. oktober')->assertSee('Ilseng fengsel');
    }

    public function test_week_and_prison_and_broadcast_choice_survive_direct_print(): void
    {
        Cache::put('schibsted_sports.premier_league.9186.last_good', ['matches' => [
            ['homeTeam' => 'Hull', 'awayTeam' => 'Tottenham', 'startsAt' => Carbon::parse('2026-10-19 21:00', 'Europe/Oslo'), 'isFinished' => false],
        ]], now()->addDays(10));
        $live = $this->listing('Premier League', 'Hull - Tottenham', '2026-10-19T17:55:00Z', 250);
        $unresolved = $this->listing('Premier League', '', '2026-10-19T18:55:00Z', 251);
        $replay = array_merge($this->listing('Premier League', 'Reprisehjem - Repriseborte', '2026-10-19T22:00:00Z', 252), ['isRerun' => true]);
        Http::fake(['tvguide.vg.no/*' => Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => [$live, $unresolved, $replay]]]), '*' => Http::response([], 404)]);
        $this->warmTv(Carbon::parse('2026-10-19', 'Europe/Oslo'), 8, 'ilseng');
        $base = '/ilseng/ukens-fotball-pa-tv';
        $this->get($base.'?uke=neste')->assertOk()->assertSee('Kamp ikke bekreftet')->assertSee('TV3+ viser sannsynligvis Hull – Tottenham')->assertSee('Avspark 21.00')->assertDontSee('Reprisehjem');
        $this->get($base.'?uke=neste&visning=repriser')->assertOk()->assertSee('Reprisehjem')
            ->assertSee('/ilseng/ukens-fotball-pa-tv/utskrift?uke=neste&amp;utvalg=standard&amp;visning=repriser', false);
        $this->get($base.'/utskrift?uke=neste&utvalg=standard&visning=repriser')->assertOk()
            ->assertSee('Ilseng fengsel')->assertSee('Kamp ikke bekreftet')->assertSee('TV3+ viser sannsynligvis Hull – Tottenham')->assertSee('Avspark 21.00')->assertSee('Reprisehjem')->assertSee('Reprise')
            ->assertSee('/ilseng/ukens-fotball-pa-tv?uke=neste&amp;utvalg=standard&amp;visning=repriser', false);
        $this->get($base.'/utskrift?uke=neste')->assertOk()->assertDontSee('Reprisehjem');
    }

    public function test_extended_and_replay_choices_preserve_week_and_change_screen_and_print_counts(): void
    {
        $broadcasts = [
            $this->listing('Premier League', 'Standardhjem - Standardborte', '2026-10-19T17:00:00Z', 301),
            $this->listing('La Liga', 'Utvidethjem - Utvidetborte', '2026-10-19T18:00:00Z', 302),
            array_merge($this->listing('La Liga', 'Reprisehjem - Repriseborte', '2026-10-19T20:00:00Z', 303), ['isRerun' => true]),
        ];
        Http::fake(['tvguide.vg.no/*' => Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => $broadcasts]]), '*' => Http::response([], 404)]);
        $this->warmTv(Carbon::parse('2026-10-19', 'Europe/Oslo'), 8);

        $standard = $this->get('/ringerike/ukens-fotball-pa-tv?uke=neste&utvalg=standard&visning=repriser')->assertOk()
            ->assertSee('Standardhjem')->assertDontSee('Utvidethjem')->assertDontSee('Reprisehjem')
            ->assertSee('/ringerike/ukens-fotball-pa-tv?uke=neste&amp;utvalg=utvidet&amp;visning=repriser', false);
        $this->assertCount(1, $standard->viewData('weeklyFootball')['matches']);

        $extended = $this->get('/ringerike/ukens-fotball-pa-tv?uke=neste&utvalg=utvidet')->assertOk()
            ->assertSee('Standardhjem')->assertSee('Utvidethjem')->assertDontSee('Reprisehjem');
        $this->assertCount(2, $extended->viewData('weeklyFootball')['matches']);
        $replays = $this->get('/ringerike/ukens-fotball-pa-tv?uke=neste&utvalg=utvidet&visning=repriser')->assertOk()
            ->assertSee('Utvidethjem')->assertSee('Reprisehjem')->assertSee('Reprise')
            ->assertSee('class="football-broadcast-choices"', false)
            ->assertSee('class="active" href="http://localhost:8086/ringerike/ukens-fotball-pa-tv?uke=neste&amp;utvalg=utvidet&amp;visning=repriser"  aria-current="page"', false)
            ->assertSee('/ringerike/ukens-fotball-pa-tv/utskrift?uke=neste&amp;utvalg=utvidet&amp;visning=repriser', false)
            ->assertSee('/ringerike/ukens-fotball-pa-tv?uke=neste&amp;utvalg=standard&amp;visning=repriser', false);
        $this->assertCount(3, $replays->viewData('weeklyFootball')['matches']);
        $print = $this->get('/ringerike/ukens-fotball-pa-tv/utskrift?uke=neste&utvalg=utvidet&visning=repriser')->assertOk()
            ->assertSee('Utvidethjem')->assertSee('Reprisehjem')->assertSee('Reprise')
            ->assertSee('/ringerike/ukens-fotball-pa-tv?uke=neste&amp;utvalg=utvidet&amp;visning=repriser', false);
        $this->assertCount(3, $print->viewData('weeklyFootball')['matches']);
    }

    public function test_weekly_page_shows_remaining_days_and_hides_past_days(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-14 12:00:00', 'Europe/Oslo'));
        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $date = $query['date'] ?? '';
            $listings = $date === '2026-10-12' ? [
                $this->listing('Premier League', 'West Ham - Arsenal', '2026-10-12T17:00:00Z', 11),
                $this->listing('Premier League', 'West Ham - Arsenal', '2026-10-12T17:00:00Z', 11),
                $this->listing('La Liga', 'Barcelona - Sevilla', '2026-10-12T19:00:00Z', 12),
                $this->listing('Serie A', 'Studio - Magasin', '2026-10-12T20:00:00Z', 13),
                array_merge($this->listing('Bundesliga', 'Bayern - Dortmund', '2026-10-12T21:00:00Z', 14), ['isRerun' => true]),
            ] : ($date === '2026-10-18' ? [
                $this->listing('Bundesliga', 'Bayern - Dortmund', '2026-10-18T17:00:00Z', 15),
            ] : []);

            if ($listings === []) {
                return Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => []]]);
            }

            return Http::response([
                ['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => $listings],
                ['channel' => ['name' => 'V sport 1', 'slug' => 'v-sport-1'], 'listings' => isset($listings[1]) ? [$listings[1]] : []],
            ]);
        });

        $this->warmTv(now('Europe/Oslo')->startOfWeek(), 7);

        $this->get('/ukens-fotball-pa-tv?utvalg=utvidet')
            ->assertOk()
            ->assertSee('class="site-logo"', false)
            ->assertSee('aria-label="Gå til forsiden"', false)
            ->assertSee('class="site-footer ', false)
            ->assertSee('mailto:innsatt@innsatt.no', false)
            ->assertSee('Uke 42')
            ->assertDontSee('Mandag 12. oktober')
            ->assertSee('Søndag 18. oktober')
            ->assertDontSee('West Ham')->assertDontSee('Arsenal')
            ->assertDontSee('Barcelona')->assertDontSee('Sevilla')
            ->assertSee('Bayern')->assertSee('Dortmund')
            ->assertDontSee('La Liga')
            ->assertSee('TV3+')->assertDontSee('V sport 1')
            ->assertSee('href="http://localhost:8086/ringerike/ukens-fotball-pa-tv?uke=denne&amp;utvalg=utvidet"', false)
            ->assertDontSee('Studio – Magasin')
            ->assertSee('Sendestart')
            ->assertSee('Mulige kamper viser avspark fra kampoppsettet');
    }

    public function test_standard_and_extended_selection_use_their_documented_competitions_and_print_keeps_it(): void
    {
        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $listings = ($query['date'] ?? '') === '2026-10-12' ? [
                $this->listing('Premier League', 'West Ham - Arsenal', '2026-10-12T17:00:00Z', 31),
                $this->listing('Eliteserien', 'Brann - Viking', '2026-10-12T18:00:00Z', 32),
                $this->listing('UEFA Champions League', 'Real Madrid - PSG', '2026-10-12T19:00:00Z', 33),
                $this->listing('La Liga', 'Barcelona - Sevilla', '2026-10-12T20:00:00Z', 34),
                $this->listing('Bundesliga', 'Bayern - Dortmund', '2026-10-12T21:00:00Z', 35),
                $this->listing('UEFA Europa League', 'Roma - Porto', '2026-10-12T22:00:00Z', 36),
                $this->listing('UEFA Conference League', 'Brugge - Basel', '2026-10-12T23:00:00Z', 37),
                $this->listing('UEFA Nations League', 'Norge - Sverige', '2026-10-12T12:00:00Z', 38),
                $this->listing('FIFA World Cup', 'Brasil - Japan', '2026-10-12T13:00:00Z', 39),
                $this->listing('Serie A', 'Milan - Inter', '2026-10-12T14:00:00Z', 40),
                $this->listing('OBOS-ligaen', 'Start - Moss', '2026-10-12T15:00:00Z', 41),
            ] : [];
            return Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => $listings]]);
        });
        $this->warmTv(now('Europe/Oslo')->startOfWeek(), 7);

        $standardPage = $this->get('/ringerike/ukens-fotball-pa-tv')->assertOk()
            ->assertSee('West Ham')->assertSee('Brann')->assertSee('Real Madrid')->assertSee('Norge')
            ->assertDontSee('Bayern')->assertDontSee('Roma')->assertDontSee('Brugge')->assertDontSee('Brasil')->assertDontSee('Milan')
            ->assertDontSee('Barcelona')
            ->assertSee('Utskriften viser TV-sendte kamper fra Eliteserien, Premier League, Nations League, Champions League og Carabao Cup i valgt uke.')
            ->assertDontSee('Utskriften viser alle identifiserbare fotballkamper i TV-guiden i valgt uke, uavhengig av liga eller turnering.')
            ->assertSee('data-weekly-football-print', false)
            ->assertSee('/ringerike/ukens-fotball-pa-tv/utskrift?uke=denne&amp;utvalg=standard', false);

        $standardPage->assertSee('weekly-football-selector__choices', false)
            ->assertSee('href="http://localhost:8086/ringerike/ukens-fotball-pa-tv?uke=denne&amp;utvalg=standard"', false)
            ->assertSee('aria-current="true"', false)
            ->assertSee('Skriv ut oversikten')
            ->assertDontSee('Vis oversikt')
            ->assertDontSee('type="radio"', false)
            ->assertDontSee('form.requestSubmit()', false);

        $selectedPage = $this->get('/ringerike/ukens-fotball-pa-tv?uke=denne&utvalg=utvidet&periode=gjenstaende');
        $selectedPage->assertOk()
            ->assertSee('Barcelona')->assertSee('Bayern')
            ->assertSee('Utskriften viser alle identifiserbare fotballkamper i TV-guiden i valgt uke, uavhengig av liga eller turnering.')
            ->assertSee('/ringerike/ukens-fotball-pa-tv/utskrift?uke=denne&amp;utvalg=utvidet', false)
            ->assertDontSee('Bare gjenstående kamper')
            ->assertDontSee('periode=', false);

        preg_match('/href="([^"]*ukens-fotball-pa-tv\/utskrift\?[^"]*)"/', $selectedPage->getContent(), $printLink);
        $this->assertNotEmpty($printLink[1] ?? null);
        $this->get(html_entity_decode($printLink[1]))->assertOk()
            ->assertSee('poster--all', false)
            ->assertSee('Utvalg: Utvidet ·', false)
            ->assertSee('Barcelona')->assertSee('Bayern');

        $this->get('/ringerike/ukens-fotball-pa-tv/utskrift')->assertOk()
            ->assertSee('poster--standard', false)
            ->assertSee('West Ham')->assertSee('Brann')->assertSee('Real Madrid')->assertSee('Norge')
            ->assertDontSee('Bayern')->assertDontSee('Roma')->assertDontSee('Brugge')->assertDontSee('Brasil')->assertDontSee('Milan')
            ->assertDontSee('Barcelona');

        $this->get('/ringerike/ukens-fotball-pa-tv?utvalg=utvidet')->assertOk()
            ->assertSee('Barcelona')->assertSee('Bayern')
            ->assertSee('Utskriften viser alle identifiserbare fotballkamper i TV-guiden i valgt uke, uavhengig av liga eller turnering.')
            ->assertDontSee('Utskriften viser TV-sendte kamper fra Eliteserien, Premier League, Nations League og Champions League i valgt uke.')
            ->assertSee('/ringerike/ukens-fotball-pa-tv/utskrift?uke=denne&amp;utvalg=utvidet', false);
        $this->get('/ringerike/ukens-fotball-pa-tv/utskrift?utvalg=utvidet')->assertOk()
            ->assertSee('poster--all', false)
            ->assertSee('Barcelona')->assertSee('Bayern')
            ->assertSee('/ringerike/ukens-fotball-pa-tv?uke=denne&amp;utvalg=utvidet', false);
    }

    public function test_selection_links_preserve_week_and_print_selection(): void
    {
        foreach ([
            ['standard', 'Standard', 'Utskriften viser TV-sendte kamper fra Eliteserien, Premier League, Nations League, Champions League og Carabao Cup i valgt uke.'],
            ['utvidet', 'Utvidet', 'Utskriften viser alle identifiserbare fotballkamper i TV-guiden i valgt uke, uavhengig av liga eller turnering.'],
        ] as [$selection, $selectionLabel, $selectionText]) {
            $this->get("/ringerike/ukens-fotball-pa-tv?uke=neste&utvalg={$selection}")->assertOk()
                ->assertSee($selectionText)
                ->assertSee('Aktivt utvalg: '.$selectionLabel.' · 0 kamper.')
                ->assertSee("/ringerike/ukens-fotball-pa-tv/utskrift?uke=neste&amp;utvalg={$selection}", false)
                ->assertSee("/ringerike/ukens-fotball-pa-tv?uke=neste&amp;utvalg=".($selection === 'standard' ? 'utvidet' : 'standard'), false)
                ->assertDontSee('periode=', false);
            $this->get("/ringerike/ukens-fotball-pa-tv/utskrift?uke=neste&utvalg={$selection}")->assertOk()
                ->assertSee('Utvalg: '.$selectionLabel.' · 0 kamper', false);
        }
    }

    public function test_weekly_page_reports_missing_local_data_without_claiming_the_source_fetch_failed(): void
    {
        Http::fake(['tvguide.vg.no/*' => Http::response([], 503)]);

        $this->get('/ukens-fotball-pa-tv')->assertOk()
            ->assertSee('Lokale TV-data mangler for 7 av 7 dager')
            ->assertDontSee('TV-guiden kunne ikke hentes')
            ->assertDontSee('Ingen direktesendte kamper fra de valgte ligaene');

        // A page view is cache-only, even when the source would fail.
        Http::assertNothingSent();
    }

    public function test_next_week_keeps_prison_selection_and_crosses_the_year_boundary(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-30 12:00:00', 'Europe/Oslo'));
        Http::fake(['tvguide.vg.no/*' => Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => []]])]);

        $this->get('/ilseng/ukens-fotball-pa-tv?fengsel=ringerike&uke=neste')->assertOk()
            ->assertSee('Neste ukes TV-sendte fotballkamper')
            ->assertSee('Uke 1')
            ->assertSee('4. januar–10. januar 2027')
            ->assertSee('Ilseng fengsel')
            ->assertSee('/ilseng/ukens-fotball-pa-tv?uke=neste', false)
            ->assertSee('weekly-football-selector', false);
    }

    public function test_exact_cached_sportsnext_names_add_logos_but_missing_teams_do_not_render_empty_images(): void
    {
        Cache::put('schibsted_sports.premier_league.9186.last_good', ['teams' => [
            1 => ['teamId' => 1, 'teamName' => 'West Ham', 'emblemUrl' => 'https://example.test/west-ham.png'],
            2 => ['teamId' => 2, 'teamName' => 'Arsenal', 'emblemUrl' => 'https://example.test/arsenal.png'],
        ]], now()->addDay());
        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $listings = ($query['date'] ?? '') === '2026-10-12' ? [$this->listing('Premier League', 'West Ham - Arsenal', '2026-10-12T17:00:00Z', 22)] : [];
            return Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => $listings]]);
        });

        $this->warmTv(now('Europe/Oslo')->startOfWeek(), 7);

        $this->get('/ukens-fotball-pa-tv')->assertOk()
            ->assertSee('https://example.test/west-ham.png', false)
            ->assertSee('https://example.test/arsenal.png', false)
            ->assertDontSee('src=""', false);
    }

    public function test_print_has_a4_layout_noindex_and_selected_prison(): void
    {
        Http::fake(['tvguide.vg.no/*' => Http::response([['channel' => ['name' => 'V sport 1', 'slug' => 'v-sport-1'], 'listings' => []]])]);

        $this->get('/ilseng/ukens-fotball-pa-tv/utskrift?fengsel=ringerike')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee('@page { size: A4 landscape;', false)
            ->assertSee('UKAS KAMPER')
            ->assertSee('football-watermark.svg', false)
            ->assertSee('Kanalutvalg: Ilseng fengsel')
            ->assertSee('Sist dataoppdatering:')
            ->assertSee('Vi har forsøkt å gjøre oversikten så korrekt og fullstendig som mulig')
            ->assertSee('class="disclaimer"', false)
            ->assertSee('break-inside:avoid', false)
            ->assertSee('poster--standard', false)
            ->assertDontSee('class="site-logo"', false)
            ->assertDontSee('class="site-footer ', false)
            ->assertDontSee('id="phpdebugbar"', false)
            ->assertSee('window.print()', false);
    }

    public function test_dense_print_uses_columns_before_reducing_type_size(): void
    {
        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $listings = [];
            if (($query['date'] ?? '') === '2026-10-12') {
                foreach (range(1, 18) as $number) {
                    $listings[] = $this->listing('Premier League', 'Lag '.$number.' - Motstander '.$number, sprintf('2026-10-12T%02d:00:00Z', $number % 20), $number + 100);
                }
            }
            return Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => $listings]]);
        });

        $this->warmTv(now('Europe/Oslo')->startOfWeek(), 7);

        $this->get('/ukens-fotball-pa-tv/utskrift?utvalg=utvidet')->assertOk()
            ->assertSee('class="days-grid days-grid--3"', false)
            ->assertSee('days-grid__column', false)
            ->assertSee('Lag 18')
            ->assertSee('break-inside:avoid', false);
    }

    public function test_print_pages_disable_debugbar_before_response_injection(): void
    {
        $debugbar = new class {
            public bool $disabled = false;

            public function disable(): void
            {
                $this->disabled = true;
            }
        };
        $this->app->instance('debugbar', $debugbar);

        app(\App\Http\Middleware\NoIndexPrintPages::class)->handle(
            \Illuminate\Http\Request::create('/ringerike/ukens-fotball-pa-tv/utskrift'),
            fn () => response('Utskrift')
        );

        $this->assertTrue($debugbar->disabled);
    }

    public function test_monday_night_uses_tv_start_time_keeps_explicit_replays_and_deduplicates_the_concrete_listing(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-25 12:00:00', 'Europe/Oslo'));
        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $date = $query['date'] ?? '';
            $listings = match ($date) {
                '2026-10-25', '2026-10-26' => [
                    $this->listingWithMetadata('LaLiga EA Sports', 'Barcelona - Real Madrid', '2026-10-25T23:00:00Z', 780216, 498227512, false, false, 36804, 'la-liga'),
                    $this->listingWithMetadata('LaLiga EA Sports', 'Real Sociedad - Levante', '2026-10-26T01:00:00Z', 780217, 498227513, false, true, 36804, 'la-liga'),
                    $this->listingWithMetadata('LaLiga EA Sports', 'Celta - Real Betis', '2026-10-26T03:00:00Z', 780218, 498227514, false, true, 36804, 'la-liga'),
                    $this->listingWithMetadata('LaLiga EA Sports', 'Før seks - Kamp', '2026-10-26T04:59:00Z', 780219, 498227515, true, false, 36804, 'la-liga'),
                    $this->listingWithMetadata('LaLiga EA Sports', 'Etter seks - Kamp', '2026-10-26T05:00:00Z', 780220, 498227516, true, false, 36804, 'la-liga'),
                    $this->listingWithMetadata('LaLiga EA Sports', 'Barcelona - Real Madrid', '2026-10-26T06:00:00Z', 780216, 498610213, false, true, 36804, 'la-liga'),
                    $this->listingWithMetadata('OBOS-ligaen', 'Begge flagg - Kamp', '2026-10-25T13:00:00Z', 777068, 498227517, true, true, 78710, 'obos-ligaen-1'),
                    $this->listingWithMetadata('OBOS-ligaen', 'Strømmen - Strømsgodset', '2026-10-25T11:55:00Z', 777067, 498227505, true, false, 78710, 'obos-ligaen-1'),
                    $this->listingWithMetadata('OBOS-ligaen: Studio', 'Studio', '2026-10-25T11:40:00Z', 782360, 498227504, true, false, 35627, 'obos-ligaen-studio'),
                    $this->listingWithMetadata('UEFA Champions League', 'Kampoppsummering', '2026-10-25T11:00:00Z', 780814, 498610330, false, true, 668379, 'uefa-champions-league-summary'),
                ],
                default => [],
            };
            return Http::response([['channel' => ['name' => 'TV 2 Sport 1', 'slug' => 'tv2-sport-1'], 'listings' => $listings]]);
        });

        $this->warmTv(Carbon::parse('2026-10-19', 'Europe/Oslo'), 8);
        $service = app(\App\Services\TvGuideService::class);
        $thisWeek = $service->getWeeklyFootballMatches(now('Europe/Oslo'), 'ringerike', 'weekly-test');
        $nextWeek = $service->getWeeklyFootballMatches(now('Europe/Oslo'), 'ringerike', 'weekly-test', 1);

        $this->assertSame(['Barcelona – Real Madrid', 'Real Sociedad – Levante', 'Celta – Real Betis', 'Før seks – Kamp'], array_column($thisWeek['mondayNightMatches'], 'name'));
        $this->assertSame(['Sendetype ikke oppgitt', 'Reprise', 'Reprise', 'Vises direkte'], array_column($thisWeek['mondayNightMatches'], 'broadcastType'));
        $this->assertContains('Strømmen – Strømsgodset', array_column($thisWeek['matches'], 'name'));
        $this->assertContains('Reprise', array_column($thisWeek['matches'], 'broadcastType'));
        $this->assertSame(['Barcelona – Real Madrid', 'Real Sociedad – Levante', 'Celta – Real Betis', 'Før seks – Kamp', 'Etter seks – Kamp', 'Barcelona – Real Madrid'], array_column($nextWeek['matches'], 'name'));
        $this->assertSame([], $nextWeek['mondayNightMatches']);

        $this->get('/ringerike/ukens-fotball-pa-tv?utvalg=utvidet&visning=repriser')->assertOk()
            ->assertSee('Natt til mandag')->assertSee('Reprise')->assertDontSee('Sendetype ikke oppgitt')
            ->assertDontSee('Kampoppsummering')->assertDontSee('>Studio<', false);
        $this->get('/ringerike/ukens-fotball-pa-tv/utskrift?utvalg=utvidet&visning=repriser')->assertOk()
            ->assertSee('Natt til mandag')->assertSee('Reprise')->assertDontSee('Sendetype ikke oppgitt');
    }

    public function test_legacy_remaining_period_url_keeps_all_matches_and_verified_live_broadcasts(): void
    {
        Cache::put('schibsted_sports.premier_league.9186.last_good', [
            'sourceFetchedAt' => '2026-10-14T11:55:00+02:00',
            'matches' => [
                ['homeTeam' => 'Arsenal', 'awayTeam' => 'Chelsea', 'startsAt' => Carbon::parse('2026-10-12 20:00', 'Europe/Oslo'), 'isFinished' => true, 'homeScore' => 2, 'awayScore' => 1, 'statusLabel' => 'Ferdig'],
                ['homeTeam' => 'Man City', 'awayTeam' => 'Newcastle', 'startsAt' => Carbon::parse('2026-10-13 20:00', 'Europe/Oslo'), 'isFinished' => true, 'homeScore' => null, 'awayScore' => null, 'statusLabel' => 'Ferdig'],
                ['homeTeam' => 'Liverpool', 'awayTeam' => 'Everton', 'startsAt' => Carbon::parse('2026-10-14 20:00', 'Europe/Oslo'), 'isFinished' => false, 'homeScore' => null, 'awayScore' => null, 'statusLabel' => 'Pågår'],
                ['homeTeam' => 'Brentford', 'awayTeam' => 'Wolves', 'startsAt' => Carbon::parse('2026-10-16 20:00', 'Europe/Oslo'), 'isFinished' => false, 'homeScore' => null, 'awayScore' => null, 'statusLabel' => 'Ikke startet'],
                ['homeTeam' => 'Villa', 'awayTeam' => 'Leeds', 'startsAt' => Carbon::parse('2026-10-17 20:00', 'Europe/Oslo'), 'isFinished' => false, 'homeScore' => null, 'awayScore' => null, 'statusLabel' => 'Avlyst'],
            ],
        ], now()->addDay());
        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $listings = ($query['date'] ?? '') === '2026-10-12' ? [
                $this->listing('Premier League', 'Arsenal - Chelsea', '2026-10-12T18:00:00Z', 51),
            ] : (($query['date'] ?? '') === '2026-10-13' ? [
                $this->listing('Premier League', 'Man City - Newcastle', '2026-10-13T18:00:00Z', 55),
            ] : (($query['date'] ?? '') === '2026-10-14' ? [
                $this->listing('Premier League', 'Liverpool - Everton', '2026-10-14T18:00:00Z', 52),
            ] : (($query['date'] ?? '') === '2026-10-16' ? [
                $this->listing('Premier League', 'Brentford - Wolves', '2026-10-16T18:00:00Z', 53),
            ] : (($query['date'] ?? '') === '2026-10-17' ? [
                $this->listing('Premier League', 'Villa - Leeds', '2026-10-17T18:00:00Z', 54),
            ] : []))));
            return Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => $listings]]);
        });
        $this->warmTv(now('Europe/Oslo')->startOfWeek(), 7);

        $this->get('/ringerike/ukens-fotball-pa-tv')->assertOk()
            ->assertSee('Vises direkte')->assertDontSee('Sluttresultat 2–1')->assertDontSee('Ikke startet');
        $remainingPage = $this->get('/ringerike/ukens-fotball-pa-tv?uke=denne&utvalg=standard&periode=gjenstaende')->assertOk()
            ->assertSee('Arsenal')->assertSee('Man City')->assertSee('Liverpool')->assertSee('Brentford')->assertSee('Villa')
            ->assertSee('Vises direkte')->assertDontSee('Sluttresultat 2–1')->assertDontSee('Ikke startet')
            ->assertSee('/ringerike/ukens-fotball-pa-tv/utskrift?uke=denne&amp;utvalg=standard', false)
            ->assertDontSee('periode=', false)
            ->assertDontSee('Bare gjenstående kamper');
        preg_match('/href="([^"]*ukens-fotball-pa-tv\/utskrift\?[^"]*)"/', $remainingPage->getContent(), $remainingPrintLink);
        $this->assertNotEmpty($remainingPrintLink[1] ?? null);
        $this->get(html_entity_decode($remainingPrintLink[1]))->assertOk()
            ->assertSee('Arsenal')->assertSee('Man City')->assertSee('Liverpool')->assertSee('Vises direkte');
        $this->get('/ringerike/ukens-fotball-pa-tv/utskrift?periode=gjenstaende')->assertOk()
            ->assertSee('Arsenal')->assertSee('Liverpool')->assertSee('Vises direkte')
            ->assertDontSee('Kamper uten bekreftet sluttstatus kan fortsatt vises.');
        $this->get('/ringerike/ukens-fotball-pa-tv?utvalg=utvidet&periode=gjenstaende')->assertOk()
            ->assertSee('Arsenal')->assertSee('Man City')->assertSee('Liverpool')
            ->assertDontSee('Bare gjenstående kamper');
        $this->get('/ringerike/ukens-fotball-pa-tv/utskrift?utvalg=utvidet&periode=gjenstaende')->assertOk()
            ->assertSee('Arsenal')->assertSee('Man City')->assertSee('Liverpool')->assertSee('Utvalg: Utvidet ·', false)
            ->assertDontSee('Kamper uten bekreftet sluttstatus kan fortsatt vises.');
    }

    public function test_replay_evidence_marks_a_unique_older_sportsnext_fixture_without_losing_broadcasts(): void
    {
        Cache::put('schibsted_sports.premier_league.9186.last_good', ['matches' => [
            ['homeTeam' => 'Arsenal', 'awayTeam' => 'Chelsea', 'startsAt' => Carbon::parse('2026-10-10 20:00', 'Europe/Oslo'), 'isFinished' => true, 'homeScore' => 1, 'awayScore' => 0, 'statusLabel' => 'Ferdig'],
        ]], now()->addDay());
        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $listings = match ($query['date'] ?? '') {
                '2026-10-11' => [array_merge($this->listing('Premier League', 'Arsenal - Chelsea', '2026-10-11T18:00:00Z', 65), ['endsAt' => '2026-10-11T20:00:00Z'])],
                '2026-10-12' => [
                    array_merge($this->listing('Premier League', 'Arsenal - Chelsea', '2026-10-12T18:00:00Z', 61), ['isRerun' => true]),
                    array_merge($this->listing('Premier League', 'Arsenal - Chelsea', '2026-10-12T20:00:00Z', 62), ['description' => 'Reprise fra lørdag']),
                    $this->listing('Premier League', 'Arsenal - Chelsea', '2026-10-12T22:00:00Z', 63),
                    array_merge($this->listing('Premier League', 'Arsenal - Chelsea', '2026-10-12T23:00:00Z', 65), ['isLive' => false]),
                ],
                '2026-10-15' => [$this->listing('Premier League', 'Arsenal - Chelsea', '2026-10-15T18:00:00Z', 64)],
                default => [],
            };
            return Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => $listings]]);
        });
        $this->warmTv(now('Europe/Oslo')->startOfWeek()->subDay(), 1);
        $this->warmTv(now('Europe/Oslo')->startOfWeek(), 7);

        $service = app(\App\Services\TvGuideService::class);
        $matches = $service->getWeeklyFootballMatches(now('Europe/Oslo'), 'ringerike', 'weekly-test');
        $this->assertCount(5, $matches['matches']);
        $this->assertSame(['2026-10-12 20:00', '2026-10-12 22:00', '2026-10-13 00:00', '2026-10-13 01:00', '2026-10-15 20:00'], array_map(fn (array $match) => $match['startsAt']->format('Y-m-d H:i'), $matches['matches']));
        $this->assertSame('Reprise', $matches['matches'][0]['broadcastType']);
        $this->assertSame('Reprise', $matches['matches'][3]['broadcastType']);
    }

    public function test_known_broadcast_type_overrides_fixture_status_and_hides_replay_result_on_page_and_print(): void
    {
        Cache::put('schibsted_sports.premier_league.9186.last_good', ['matches' => [
            ['homeTeam' => 'Arsenal', 'awayTeam' => 'Chelsea', 'startsAt' => Carbon::parse('2026-10-16 20:00', 'Europe/Oslo'), 'isFinished' => false, 'statusLabel' => 'Ikke startet'],
            ['homeTeam' => 'Liverpool', 'awayTeam' => 'Everton', 'startsAt' => Carbon::parse('2026-10-16 18:00', 'Europe/Oslo'), 'isFinished' => true, 'homeScore' => 3, 'awayScore' => 1, 'statusLabel' => 'Ferdig'],
        ]], now()->addDay());
        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $listings = ($query['date'] ?? '') === '2026-10-16' ? [
                $this->listing('Premier League', 'Arsenal - Chelsea', '2026-10-16T18:55:00Z', 81),
                array_merge($this->listing('Premier League', 'Liverpool - Everton', '2026-10-16T21:00:00Z', 82), ['isRerun' => true]),
            ] : [];
            return Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => $listings]]);
        });
        $this->warmTv(now('Europe/Oslo')->startOfWeek(), 7);

        $matches = app(\App\Services\TvGuideService::class)->getWeeklyFootballMatches(now('Europe/Oslo'), 'ringerike', 'weekly-test');
        $this->assertSame(['Vises direkte', 'Reprise'], array_column($matches['matches'], 'broadcastType'));
        $this->assertSame(['Vises direkte', 'Reprise'], array_column($matches['matches'], 'statusLabel'));
        $this->assertSame([null, null], array_column($matches['matches'], 'result'));

        foreach (['/ringerike/ukens-fotball-pa-tv', '/ringerike/ukens-fotball-pa-tv/utskrift'] as $route) {
            $this->get($route.'?visning=repriser')->assertOk()
                ->assertSee('Vises direkte')->assertSee('Reprise')
                ->assertDontSee('Ikke startet')->assertDontSee('Sluttresultat 3–1');
        }
    }

    public function test_carabao_cup_appears_in_weekly_pages_and_print_without_sportsnext(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00', 'Europe/Oslo'));
        $listing = $this->listing('Carabao Cup: Manchester City – Bradford', '', '2026-12-15T19:55:00Z', 901);
        $listing['id'] = 901;
        $replay = array_merge($this->listing('EFL Cup', 'Reprisehjem - Repriseborte', '2026-12-15T22:00:00Z', 902), ['isRerun' => true]);
        $studio = $this->listing('Carabao Cup', 'Studio - Høydepunkter', '2026-12-15T18:00:00Z', 903);
        Http::fake(['tvguide.vg.no/*' => Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => [$listing, $listing, $replay, $studio]]]), '*' => Http::response([], 404)]);
        $this->warmTv(Carbon::parse('2026-12-14', 'Europe/Oslo'), 8, 'ilseng');
        foreach (['', '/utskrift'] as $suffix) {
            $response = $this->get('/ilseng/ukens-fotball-pa-tv'.$suffix.'?utvalg=standard&visning=repriser')->assertOk()
                ->assertSee('Manchester City')->assertSee('Bradford')->assertSee('20.55')->assertSee('Carabao Cup')
                ->assertSee('Reprisehjem')->assertSee('Reprise')->assertDontSee('Høydepunkter');
            $this->assertCount(2, $response->viewData('weeklyFootball')['matches']);
        }
    }

    public function test_cup_aliases_require_english_evidence_for_ambiguous_league_cup(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00', 'Europe/Oslo'));
        $listings = [];
        foreach (['Carabao Cup', 'EFL Cup', 'English League Cup', 'Den engelske ligacupen'] as $index => $title) {
            $listings[] = $this->listing($title, 'Lag '.$index.' - Motstander '.$index, '2026-12-15T1'.$index.':00:00Z', 1000 + $index);
        }
        $english = $this->listing('League Cup', 'English Home - English Away', '2026-12-15T17:00:00Z', 1005);
        $english['tournament'] = ['id' => 39, 'countryCode' => '_gb-eng'];
        $scottish = $this->listing('League Cup', 'Scottish Home - Scottish Away', '2026-12-15T18:00:00Z', 1006);
        $scottish['tournament'] = ['id' => 64, 'countryCode' => '_gb-sct'];
        Http::fake(['tvguide.vg.no/*' => Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => array_merge($listings, [$english, $scottish])]]), '*' => Http::response([], 404)]);
        $this->warmTv(Carbon::parse('2026-12-14', 'Europe/Oslo'), 8, 'ilseng');
        $response = $this->get('/ilseng/ukens-fotball-pa-tv')->assertOk()->assertSee('English Home')->assertDontSee('Scottish Home');
        $this->assertCount(5, $response->viewData('weeklyFootball')['matches']);
    }

    public function test_verified_vg_manchester_city_bradford_broadcast_in_both_views_and_weeks(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 12:00', 'Europe/Oslo'));
        $listing = [
            'id' => 508018977,
            'title' => ['id' => 668402, 'type' => 'sportsTitle', 'slug' => 'carabao-cup', 'title' => 'Carabao Cup'],
            'sportsEvent' => ['id' => 801076, 'name' => 'Manchester City - Bradford'],
            'startsAt' => '2026-12-15T19:55:00Z', 'isLive' => true, 'isRerun' => false,
        ];
        Http::fake(['tvguide.vg.no/*' => Http::response([['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => [$listing]]]), '*' => Http::response([], 404)]);
        foreach (['ringerike', 'ilseng'] as $prison) {
            $this->warmTv(Carbon::parse('2026-12-14', 'Europe/Oslo'), 8, $prison);
            foreach (['2026-12-07' => 'neste', '2026-12-14' => 'denne'] as $now => $week) {
                Carbon::setTestNow(Carbon::parse($now.' 12:00', 'Europe/Oslo'));
                foreach (['standard', 'utvidet'] as $selection) {
                    foreach (['', '/utskrift'] as $suffix) {
                        $this->get('/'.$prison.'/ukens-fotball-pa-tv'.$suffix.'?uke='.$week.'&utvalg='.$selection)
                            ->assertOk()->assertSee('Manchester City')->assertSee('Bradford')->assertSee('20.55')->assertSee('TV3+');
                    }
                }
            }
            Carbon::setTestNow(Carbon::parse('2026-12-07 12:00', 'Europe/Oslo'));
        }
    }

    public function test_cup_uses_each_prisons_channels_and_both_weeks_in_page_and_print(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00', 'Europe/Oslo'));
        Http::fake(function ($request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $date = $query['date'] ?? '';
            if (! in_array($date, ['2026-12-15', '2026-12-22'], true)) return Http::response([]);
            $start = $date.'T19:55:00Z';
            return Http::response([
                ['channel' => ['name' => 'NRK1', 'slug' => 'nrk1'], 'listings' => [$this->listing('Carabao Cup', 'Felles hjem - Felles borte', $start, 2001)]],
                ['channel' => ['name' => 'TV3+', 'slug' => 'tv3-plus'], 'listings' => [$this->listing('EFL Cup', 'TV3 hjem - TV3 borte', $start, 2002)]],
            ]);
        });
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            $this->warmTv(Carbon::parse('2026-12-14', 'Europe/Oslo'), 15, $prison);
            foreach (['denne', 'neste'] as $week) {
                foreach (['standard', 'utvidet'] as $selection) {
                    foreach (['', '/utskrift'] as $suffix) {
                        $response = $this->get('/'.$prison.'/ukens-fotball-pa-tv'.$suffix.'?uke='.$week.'&utvalg='.$selection)
                            ->assertOk()->assertSee('Felles hjem');
                        if ($prison === 'kongsvinger') $response->assertDontSee('TV3 hjem');
                        else $response->assertSee('TV3 hjem');
                    }
                }
            }
        }
    }

    private function listing(string $title, string $name, string $startsAt, int $id): array
    {
        return [
            'title' => ['type' => 'sportsTitle', 'title' => $title],
            'sportsEvent' => ['id' => $id, 'name' => $name],
            'startsAt' => $startsAt,
            'isLive' => true,
            'isRerun' => false,
        ];
    }

    private function listingWithMetadata(string $title, string $name, string $startsAt, int $eventId, int $listingId, bool $isLive, bool $isRerun, int $titleId, string $slug): array
    {
        return [
            'id' => $listingId,
            'title' => ['id' => $titleId, 'type' => 'sportsTitle', 'title' => $title, 'slug' => $slug],
            'sportsEvent' => ['id' => $eventId, 'name' => $name],
            'startsAt' => $startsAt,
            'isLive' => $isLive,
            'isRerun' => $isRerun,
        ];
    }
}
