<?php

namespace Tests\Feature;

use App\Services\PlannedSiteChangesService;
use App\Services\SportsNextSeasonSelectionService;
use Illuminate\Support\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SportPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_competition_buttons_show_the_selected_cached_season_for_every_prison(): void
    {
        Http::fake();
        $labels = [
            'eliteserien' => ['Eliteserien 2026', 'Eliteserien 2026'],
            'obos_ligaen' => ['OBOS-ligaen 2026', 'OBOS-ligaen 2026'],
            'premier_league' => ['Premier League 2026/27', 'Premier League 2026/27'],
            'la_liga' => ['LaLiga 2026/2027', 'La Liga 2026/2027'],
            'bundesliga' => ['Bundesliga 2026/2027', 'Bundesliga 2026/2027'],
            'champions_league' => ['UEFA Champions League 2026/2027', 'Champions League 2026/2027'],
            'europa_league' => ['UEFA Europa League 2026/2027', 'Europa League 2026/2027'],
            'conference_league' => ['UEFA Conference League 2026/2027', 'Conference League 2026/2027'],
            'nations_league' => ['UEFA Nations League 2026/2028', 'Nations League 2026/2028'],
        ];
        foreach ($labels as $key => [$source, $expected]) {
            $definition = config('services.schibsted_sports.competitions.'.$key);
            $default = (int) config('services.schibsted_sports.'.$definition['season_config']);
            Cache::forever('schibsted_sports.'.$key.'.'.$default.'.last_good', ['seasonName' => $source]);
        }

        // A selected season must win over the previously configured season.
        $selectedId = 54321;
        app(SportsNextSeasonSelectionService::class)->upsert('premier_league', ['selected_season_id' => $selectedId]);
        Cache::forever('schibsted_sports.premier_league.'.$selectedId.'.last_good', ['seasonName' => 'Premier League 2028/29']);
        $labels['premier_league'][1] = 'Premier League 2028/29';
        $selectedEliteserienId = 54322;
        app(SportsNextSeasonSelectionService::class)->upsert('eliteserien', [
            'selected_season_id' => $selectedEliteserienId,
            'api_current_season_id' => $selectedEliteserienId,
            'api_current_season_name' => 'Eliteserien 2029',
        ]);
        $labels['eliteserien'][1] = 'Eliteserien 2029';

        foreach (array_keys(config('prisons.all')) as $prison) {
            $page = $this->get('/'.$prison.'/sport')->assertOk()->assertDontSee('Sesong-ID');
            foreach ($labels as [$source, $expected]) {
                $page->assertSee($expected);
            }
            $page->assertDontSee('Premier League 2026/27')->assertSee('Carabao Cup')->assertSee('Håndball-EM');
        }
        Http::assertNothingSent();
    }

    public function test_missing_or_unusable_season_metadata_shows_only_competition_names(): void
    {
        Http::fake();
        Cache::flush();
        $definition = config('services.schibsted_sports.competitions.premier_league');
        $id = (int) config('services.schibsted_sports.'.$definition['season_config']);
        Cache::forever('schibsted_sports.premier_league.'.$id.'.last_good', ['seasonName' => 'Sesong-ID: '.$id]);
        $eliteserien = config('services.schibsted_sports.competitions.eliteserien');
        $eliteserienId = (int) config('services.schibsted_sports.'.$eliteserien['season_config']);
        Cache::forever('schibsted_sports.eliteserien.'.$eliteserienId.'.last_good', ['seasonName' => 'Ukjent']);
        foreach (array_keys(config('prisons.all')) as $prison) {
            $page = $this->get('/'.$prison.'/sport')->assertOk()->assertDontSee('Sesong-ID');
            foreach (config('sport.categories') as $items) {
                foreach ($items as $item) {
                    $page->assertSee($item['name']);
                }
            }
            $this->assertDoesNotMatchRegularExpression('/\b(?:9186|8766)\b/', $page->getContent());
        }
        Http::assertNothingSent();
    }

    public function test_sport_navigation_for_each_prison_uses_configured_links_without_external_requests(): void
    {
        Http::fake();
        foreach (array_keys(config('prisons.all')) as $prison) {
            $home = $this->get('/'.$prison)->assertOk();
            $home->assertSee('href="/'.$prison.'/sport"', false)->assertSee('Ligaer, cuper og mesterskap');
            $home->assertDontSee('href="/'.$prison.'/premier-league"', false);
            if (config('prisons.all.'.$prison.'.features.tv')) {
                $home->assertSeeInOrder(['Fotball på TV', 'Sport – tabeller og kampprogram']);
            } else {
                $home->assertDontSee('href="/'.$prison.'/ukens-fotball-pa-tv"', false);
            }
            Http::fake();
            $page = $this->get('/'.$prison.'/sport?prison=ringerike')->assertOk()
                ->assertSee('href="/'.$prison.'"', false)->assertSee('Tilbake til forsiden')
                ->assertSeeInOrder(['Norsk fotball', 'Internasjonal fotball', 'Europeiske cuper', 'Landslagsfotball', 'Håndball']);
            foreach (config('sport.categories') as $items) {
                foreach ($items as $item) {
                    $page->assertSee('href="'.route($item['route'], $prison, false).'"', false)->assertSee($item['name']);
                }
            }
            $page->assertDontSee('Fotball-VM');
            Http::assertNothingSent();
        }
    }

    public function test_nations_badge_and_planned_changes_share_the_same_boundaries(): void
    {
        config(['nations_league_badge.starts_at' => '2027-02-01 00:00:00', 'nations_league_badge.duration_days' => 7]);
        try {
            foreach (['2027-01-31 23:59:59' => false, '2027-02-01 00:00:00' => true, '2027-02-07 23:59:59' => true, '2027-02-08 00:00:00' => false] as $time => $visible) {
                Carbon::setTestNow(Carbon::parse($time, 'Europe/Oslo'));
                $response = $this->get('/ilseng/sport')->assertOk();
                $visible ? $response->assertSee('>NY<', false) : $response->assertDontSee('>NY<', false);
            }
            $changes = app(PlannedSiteChangesService::class)->upcoming(Carbon::parse('2027-01-31', 'Europe/Oslo'));
            $events = collect($changes)->filter(fn ($change) => ($change['preview']['element'] ?? '') === 'Nations League på sportssiden')->values();
            $this->assertCount(2, $events);
            $this->assertSame('2027-02-01 00:00:00', $events[0]['date']->format('Y-m-d H:i:s'));
            $this->assertSame('2027-02-08 00:00:00', $events[1]['date']->format('Y-m-d H:i:s'));
            Carbon::setTestNow(Carbon::parse('2027-01-31', 'Europe/Oslo'));
            $this->withSession(['admin_authenticated' => true])->get('/adm?planned_changes_display=all')->assertOk()->assertSee('Nations League på sportssiden');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_configured_addition_and_admin_design_preview_use_the_new_structure(): void
    {
        $categories = config('sport.categories');
        $categories['Norsk fotball'][] = ['name' => 'Eksempelliga', 'route' => 'prison.eliteserien.index'];
        config(['sport.categories' => $categories]);

        $this->get('/kongsvinger/sport')->assertOk()->assertSee('Eksempelliga');
        $theme = array_key_first(config('front_page_themes.themes'));
        $this->withSession(['admin_authenticated' => true])->get('/admin/design-test/'.$theme)
            ->assertOk()->assertSee('Sport – tabeller og kampprogram')->assertDontSee('href="/ringerike/premier-league"', false);
    }
}
