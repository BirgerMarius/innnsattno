<?php

namespace Tests\Feature;

use App\Services\PlannedSiteChangesService;
use Illuminate\Support\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SportPageTest extends TestCase
{
    use RefreshDatabase;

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
