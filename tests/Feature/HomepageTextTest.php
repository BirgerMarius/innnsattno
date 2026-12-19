<?php

namespace Tests\Feature;

use App\Services\LocalNewsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HomepageTextTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    private const OFFICER_TRIBUTE = 'Hver dag bidrar fengselsbetjenter til trygghet, håp og nye muligheter – med profesjonalitet, menneskelighet og mot gjør dere en uvurderlig forskjell for hele samfunnet.';

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
    }

    public function testHomepageContainsReorganizedActionsAndNoOfficerTribute(): void
    {
        $response = $this->get(route('tv'));

        $response
            ->assertOk()
            ->assertSee('Skriv ut TV-guide – Ringerike fengsel')
            ->assertSee('href="/ringerike/tv-utskrift"', false)
            ->assertSee('Bønnetider – Ringerike fengsel')
            ->assertSee('href="/ringerike/bonnetider"', false)
            ->assertSee('Værmelding – Ringerike fengsel')
            ->assertSee('href="/ringerike/vaer"', false)
            ->assertSee('href="'.route('prison.visitation', 'ringerike').'"', false)
            ->assertSee('ℹ️ Ringerike fengsel')
            ->assertDontSee('prison-actions-heading')
            ->assertSee('href="/oppdrag?prison=ringerike"', false)
            ->assertSee('Spinn hjulet')
            ->assertSee('href="'.app(\App\Services\PrisonContext::class)->contextUrl(route('feedback.create')).'"', false)
            ->assertSee('Har du en idé?')
            ->assertDontSee(self::OFFICER_TRIBUTE);

        $this->assertSame(1, substr_count((string) $response->getContent(), 'Visitasjonsrullett'));
        $response->assertDontSee('Visitasjonsrullett – Ilseng');
        $this->assertMatchesRegularExpression(
            '/prison-actions--with-task-wheel.*?Visitasjonsrullett – Ringerike fengsel.*?ℹ️ Ringerike fengsel.*?href="\/oppdrag\?prison=ringerike".*?Spinn hjulet.*?<\/section>.*?Fangenytt/s',
            (string) $response->getContent()
        );
    }

    public function testEveryPrisonHomepageKeepsTheSharedHeaderAndTaskWheel(): void
    {
        foreach (config('prisons.all') as $slug => $prison) {
            $this->get('/'.$slug)
                ->assertOk()
                ->assertSee('site-header__brand-row', false)
                ->assertSee('data-oslo-clock', false)
                ->assertSee('site-header__message-slot', false)
                ->assertSee('prison-actions--with-task-wheel', false)
                ->assertSee('front-page-btn--task-wheel', false)
                ->assertSee('Spinn hjulet')
                ->assertSee('href="/oppdrag?prison='.$slug.'"', false);
        }
    }

    public function testEveryPrisonHomepageShowsEachFootballCompetitionNameOnlyOnce(): void
    {
        $providerSeasonNames = [
            'premier_league' => 'Premier League 2026/2027',
            'eliteserien' => 'Eliteserien 2026',
            'obos_ligaen' => 'OBOS-ligaen 2026',
            'la_liga' => 'LaLiga 2026/2027',
            'bundesliga' => 'Bundesliga 2026/2027',
            'champions_league' => 'Champions League 2026/2027',
            'europa_league' => 'Europa League 2026/2027',
            'conference_league' => 'UEFA Europa Conference League 2026/2027',
            'nations_league' => 'UEFA Nations League 2026/2028',
        ];

        foreach ($providerSeasonNames as $key => $seasonName) {
            $seasonId = config('services.schibsted_sports.'.$key.'_season_id');
            Cache::forever('schibsted_sports.'.$key.'.'.$seasonId.'.last_good', ['seasonName' => $seasonName]);
        }

        foreach (config('prisons.all') as $slug => $prison) {
            $response = $this->get('/'.$slug)->assertOk();

            foreach ([
                'Premier League 2026/2027', 'Eliteserien 2026', 'OBOS-ligaen 2026',
                'La Liga 2026/2027', 'Bundesliga 2026/2027', 'Champions League 2026/2027',
                'Europa League 2026/2027', 'Conference League 2026/2027', 'Nations League 2026/2028',
            ] as $label) {
                $response->assertSee($label);
            }

            $response->assertDontSee('Premier League Premier League')
                ->assertDontSee('La Liga LaLiga')
                ->assertDontSee('Conference League UEFA')
                ->assertDontSee('Nations League UEFA');
        }
    }

    public function testHomepageMarksQuizAsUnderDevelopment(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-01 00:00:00', 'Europe/Oslo'));
        Cache::put(app(LocalNewsService::class)->cacheKey('ringerike'), [[
            'title' => 'Lokal sak for rekkefølgetest',
            'url' => 'https://www.ringblad.no/lokal-sak/s/5-45-600',
            'published_at' => null,
            'is_subscription' => false,
            'image_url' => null,
        ]], 60);

        $response = $this->get(route('tv'));

        $response
            ->assertOk()
            ->assertSee('Lag en quiz')
            ->assertSee('Tidsfordriv')
            ->assertSee('Spill og oppgaver – på skjerm og papir')
            ->assertSee('Under utvikling')
            ->assertDontSee('NYHET')
            ->assertDontSee('TEST')
            ->assertSee('front-page-btn--test', false)
            ->assertSee('⚽ Fotball på TV')
            ->assertSee('Ukeoversikt og plakat')
            ->assertSeeInOrder([
                'Spinn hjulet',
                'Fotball på TV',
                'Premier League',
                'Eliteserien',
                'Champions League',
                'Europa League',
                'Conference League',
                'Nations League',
                'Tidsfordriv',
                'Månedskalender – For utskrift',
                'Lag en quiz',
                'Lær noe nytt',
                'Mat/oppskrifter',
            ]);

        $response->assertSeeInOrder([
            'Spinn hjulet',
            'Lokale nyheter om Ringerike fengsel',
            'Anbefalt fagstoff',
            'Fagnyheter',
            'Har du en idé?',
        ]);

        $content = (string) $response->getContent();
        $this->assertSame(3, substr_count($content, 'front-page-btn--test'));
        $this->assertSame(1, substr_count($content, 'front-page-quiz-badges'));
        $this->assertSame(11, substr_count($content, 'front-page-btn--football'));
        $this->assertSame(1, preg_match('/href="[^"]*\/ukens-fotball-pa-tv"[^>]*front-page-btn--football[^>]*>\s*<span class="front-page-btn-title">⚽ Fotball på TV.*?<\/span>\s*<small>Ukeoversikt og plakat<\/small>/s', $content));
        $this->assertSame(0, preg_match('/href="\/(?:tidsfordriv|ordjakt)"[^>]*front-page-btn--football/', $content));
        $this->assertSame(0, preg_match('/href="\/ordjakt"[^>]*front-page-btn--wide/', $content));
        $this->assertSame(1, preg_match('/front-page-btn--wide" role="button">\s*<i class="far fa-calendar-alt">/s', $content));
        $this->assertSame(1, substr_count($content, 'Tidsfordriv'));
    }

    public function testCalendarPlacementChangesAtNewYearForEveryPrison(): void
    {
        try {
            foreach (['2026-12-31 22:59:59 UTC' => true, '2026-12-31 23:00:00 UTC' => false, '2027-01-02 12:00:00 UTC' => false] as $time => $promoted) {
                Carbon::setTestNow(Carbon::parse($time));
                foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
                    $content = (string) $this->get('/'.$prison)->assertOk()->getContent();
                    preg_match('/<section class="shared-actions".*?<\/section>/s', $content, $section);
                    $this->assertNotEmpty($section);
                    $html = $section[0];
                    $this->assertSame(1, substr_count($html, 'Månedskalender – For utskrift'));
                    $this->assertStringContainsString('href="'.route('calendar.index').'?prison='.$prison.'" class="btn btn-warning btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--wide" role="button"', $html);
                    $labels = ['Fangenytt', 'Håndball-EM', 'Premier League', 'Carabao Cup', 'Eliteserien', 'OBOS-ligaen', 'La Liga', 'Bundesliga', 'Champions League', 'Europa League', 'Conference League', 'Nations League', 'Tidsfordriv', 'Lag en quiz', 'Lær noe nytt', 'Mat/oppskrifter'];
                    if ($prison !== 'kongsvinger') {
                        array_splice($labels, 1, 0, ['Fotball på TV']);
                    }
                    array_splice($labels, $promoted ? 0 : array_search('Lag en quiz', $labels), 0, ['Månedskalender – For utskrift']);
                    $position = -1;
                    foreach ($labels as $label) {
                        $next = strpos($html, $label, $position + 1);
                        $this->assertNotFalse($next, $prison.' '.$time.' '.$label);
                        $position = $next;
                    }
                }
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function testHomepageShowsTheNationsLeagueNewBadgeOnlyDuringLaunchWeek(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-24 12:00:00', 'Europe/Oslo'));
        $this->get(route('tv'))->assertOk()->assertSee('front-page-new-badge', false)->assertSee('>NY<', false);

        Carbon::setTestNow(Carbon::parse('2026-09-28 00:00:00', 'Europe/Oslo'));
        $this->get(route('tv'))->assertOk()->assertDontSee('front-page-new-badge', false);
        Carbon::setTestNow();
    }

    public function test_tidsfordriv_button_is_wide_and_shows_its_fixed_new_badge_for_fourteen_days(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-24 17:00:00', 'Europe/Oslo'));
        $this->get(route('tv'))->assertOk()
            ->assertSee('🧩 Tidsfordriv')
            ->assertSee('Spill og oppgaver – på skjerm og papir')
            ->assertSee('front-page-btn--wide', false)
            ->assertSee('aria-label="Nyhet"', false);

        Carbon::setTestNow(Carbon::parse('2026-11-07 17:00:00', 'Europe/Oslo'));
        $this->get(route('tv'))->assertOk()->assertDontSee('🧩 Tidsfordriv <span class="front-page-new-badge"', false);
        Carbon::setTestNow();
    }

    public function test_tidsfordriv_button_has_separate_title_and_description_blocks_for_every_prison_front_page(): void
    {
        foreach (array_keys(config('prisons.all')) as $prison) {
            $content = (string) $this->get('/'.$prison)->assertOk()->getContent();

            $this->assertSame(1, preg_match(
                '/href="\/tidsfordriv\?prison='.$prison.'"[^>]*front-page-btn--pastimes[^>]*>\s*<span class="front-page-btn-title">🧩 Tidsfordriv.*?<\/span>\s*<small class="front-page-btn-description">Spill og oppgaver – på skjerm og papir<\/small>/s',
                $content,
            ));
        }
    }

    public function testActivitiesNewBadgeUsesTheFixedOsloPublicationTimeAndExpiresAfterFourteenDays(): void
    {
        Config::set('activities.published_at', '2026-10-09 09:00:00');

        Carbon::setTestNow(Carbon::parse('2026-10-09 08:59:59', 'Europe/Oslo'));
        $this->get(route('tv'))->assertOk()->assertDontSee('>Nyhet<', false);

        Carbon::setTestNow(Carbon::parse('2026-10-09 09:00:00', 'Europe/Oslo'));
        $this->get(route('tv'))->assertOk()->assertDontSee('>Nyhet<', false)->assertSee('Under utvikling');

        Carbon::setTestNow(Carbon::parse('2026-10-23 08:59:59', 'Europe/Oslo'));
        $this->get(route('tv'))->assertOk()->assertDontSee('>Nyhet<', false)->assertSee('Under utvikling');

        Carbon::setTestNow(Carbon::parse('2026-10-23 09:00:00', 'Europe/Oslo'));
        $this->get(route('tv'))->assertOk()->assertDontSee('>Nyhet<', false)->assertSee('Under utvikling');
        Carbon::setTestNow();
    }

    public function test_weekly_football_tv_new_badge_uses_its_own_configured_oslo_publication_time(): void
    {
        Config::set('weekly_football_tv.published_at', '2026-10-09 09:00:00');

        Carbon::setTestNow(Carbon::parse('2026-10-09 08:59:59', 'Europe/Oslo'));
        $this->get(route('tv'))->assertOk()->assertDontSee('>Nyhet<', false);

        Carbon::setTestNow(Carbon::parse('2026-10-23 08:59:59', 'Europe/Oslo'));
        $this->get(route('tv'))->assertOk()->assertSee('>Nyhet<', false);

        Carbon::setTestNow(Carbon::parse('2026-10-23 09:00:00', 'Europe/Oslo'));
        $this->get(route('tv'))->assertOk()->assertDontSee('>Nyhet<', false);
        Carbon::setTestNow();
    }
}
