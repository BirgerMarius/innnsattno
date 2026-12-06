<?php

namespace Tests\Feature;

use App\Services\PrisonContext;
use Tests\TestCase;

class PrisonNavigationContextTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;
    public function test_navigation_through_pastimes_and_switching_prison(): void
    {
        $this->get('/kongsvinger')->assertOk()->assertSee('href="/tidsfordriv?prison=kongsvinger"', false);
        $this->get('/tidsfordriv?prison=kongsvinger')->assertOk()->assertSee('href="/tidsfordriv/binaer?prison=kongsvinger"', false);
        $this->get('/tidsfordriv/binaer?prison=kongsvinger')->assertOk()
            ->assertSee('href="/tidsfordriv?prison=kongsvinger"', false)
            ->assertSee('/tidsfordriv/binaer/utskrift?oppgave=')
            ->assertSee('prison=kongsvinger');
        $this->get('/tidsfordriv/binaer/utskrift?prison=kongsvinger')->assertOk()->assertSee('prison=kongsvinger');
        $this->get('/tidsfordriv?prison=kongsvinger')->assertOk()->assertSee('href="/kongsvinger"', false);
        $this->get('/kongsvinger')->assertOk()->assertSee('href="/ilseng"', false);
        $this->get('/ilseng')->assertOk()->assertSee('href="/tidsfordriv?prison=ilseng"', false);
        $this->get('/tidsfordriv?prison=ilseng')->assertOk()->assertSee('href="/tidsfordriv/binaer?prison=ilseng"', false);
        $this->get('/tidsfordriv/binaer?prison=ilseng')->assertOk()->assertSee('href="/tidsfordriv?prison=ilseng"', false)->assertSee('href="/ilseng"', false);
    }

    public function test_shared_forms_and_print_returns_keep_context(): void
    {
        foreach (['/ordjakt', '/manedskalender', '/mat-oppskrifter'] as $path) {
            $this->get($path.'?prison=kongsvinger')->assertOk()->assertSee('name="prison" value="kongsvinger"', false);
        }
        $this->get('/spillforslag?prison=kongsvinger')->assertOk()->assertSee('prison=kongsvinger');
        $this->get('/quiz?prison=kongsvinger')->assertOk()->assertSee('prison=kongsvinger');
        $this->get('/forslag-og-tilbakemeldinger?prison=kongsvinger')->assertOk()->assertSee('prison=kongsvinger');
        $this->get('/tidsfordriv/labyrint?prison=kongsvinger')->assertRedirect('/tidsfordriv?prison=kongsvinger');
    }

    public function test_shared_pages_build_the_home_link_from_the_url_context(): void
    {
        foreach (array_keys(config('prisons.all')) as $prison) {
            $this->get('/tidsfordriv?prison='.$prison)
                ->assertOk()
                ->assertSee('data-prison-context="'.$prison.'"', false)
                ->assertSee('href="/'.$prison.'"', false)
                ->assertSee('site-header__prison-context', false)
                ->assertSee(config('prisons.all.'.$prison.'.name'))
                ->assertSee('Til forsiden');
        }
    }

    public function test_each_front_page_keeps_its_context_for_shared_and_prefixed_pages(): void
    {
        foreach (array_keys(config('prisons.all')) as $prison) {
            $this->get('/'.$prison)
                ->assertOk()
                ->assertSee('href="/tidsfordriv?prison='.$prison.'"', false)
                ->assertSee('href="/'.$prison.'/ukens-fotball-pa-tv"', false);

            $this->get('/'.$prison.'/ukens-fotball-pa-tv')
                ->assertOk()
                ->assertSee('href="/'.$prison.'"', false);
        }
    }

    public function test_direct_shared_page_visit_defaults_to_ringerike(): void
    {
        $this->get('/tidsfordriv')
            ->assertOk()
            ->assertSee('data-prison-context="ringerike"', false)
            ->assertSee('href="/ringerike"', false);
    }

    public function test_prison_prefix_cannot_be_overridden_by_query_context(): void
    {
        $this->get('/ilseng/ukens-fotball-pa-tv?prison=ringerike')
            ->assertOk()
            ->assertSee('href="/ilseng"', false)
            ->assertSee('data-prison-context="ilseng"', false);
    }

    public function test_prefixed_pages_show_their_own_prison_context(): void
    {
        foreach (array_keys(config('prisons.all')) as $prison) {
            $this->get('/'.$prison.'/aktivitetsrom?prison=ringerike')
                ->assertOk()
                ->assertSee('site-header__prison-context', false)
                ->assertSee(config('prisons.all.'.$prison.'.name'))
                ->assertSee('href="/'.$prison.'"', false);
        }
    }

    public function test_front_pages_do_not_repeat_the_prison_context_line(): void
    {
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            $this->get('/'.$prison)
                ->assertOk()
                ->assertDontSee('site-header__prison-context', false);
        }
    }

    public function test_shared_link_builder_preserves_query_and_prefixed_urls(): void
    {
        $this->get('/tidsfordriv?prison=kongsvinger');
        $context = app(PrisonContext::class);

        $this->assertSame('/quiz?difficulty=easy&prison=kongsvinger', $context->contextUrl('/quiz?difficulty=easy'));
        $this->assertSame('/ilseng/bonnetider', $context->contextUrl('/ilseng/bonnetider'));
    }

    public function test_shared_link_builder_adds_context_to_local_absolute_urls(): void
    {
        $this->get('/tidsfordriv?prison=ilseng');

        $this->assertSame(url('/quiz').'?prison=ilseng', app(PrisonContext::class)->contextUrl(url('/quiz')));
    }
}
