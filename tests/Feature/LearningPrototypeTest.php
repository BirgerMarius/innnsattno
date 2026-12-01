<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LearningPrototypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_learning_index_links_to_theory_with_prison_context(): void
    {
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            $response = $this->get('/laer-noe-nytt?prison='.$prison)
                ->assertOk()
                ->assertSee('Lær noe nytt')
                ->assertSee('Teoriprøve klasse B – øving og utskrift')
                ->assertSee('href="/laer-noe-nytt/teoriprove-klasse-b?prison='.$prison.'"', false)
                ->assertSee('<i class="fas fa-car" aria-hidden="true"></i>', false)
                ->assertDontSee('repetisjonshefte-klasse-b.pdf')
                ->assertDontSee('teoriprovehefte-klasse-b.pdf');

            $this->assertSame(1, substr_count($response->getContent(), 'Teoriprøve klasse B – øving og utskrift'));
        }
    }

    public function test_driving_theory_keeps_prison_and_online_practice(): void
    {
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            $response = $this->get('/laer-noe-nytt/teoriprove-klasse-b?prison='.$prison)
                ->assertOk()
                ->assertSee('href="/laer-noe-nytt?prison='.$prison.'"', false)
                ->assertSee('<i class="fas fa-car" aria-hidden="true"></i>', false)
                ->assertSee('href="#oppgave-1"', false)
                ->assertSee('id="oppgave-1"', false)
                ->assertSee('id="oppgave-45"', false)
                ->assertSee('class="theory-error-label" hidden>Feil svar', false)
                ->assertSee('class="theory-unanswered" hidden>Ubesvart', false)
                ->assertSee('id="theory-errors"', false)
                ->assertSee('Sjekk svarene')
                ->assertSee('Vis fasit og forklaringer')
                ->assertSee('href="/'.$prison.'/laer-noe-nytt/teoriprove-klasse-b/repetisjon/utskrift"', false)
                ->assertSee('href="/'.$prison.'/laer-noe-nytt/teoriprove-klasse-b/prove/utskrift"', false);
            $this->assertSame(45, substr_count($response->getContent(), '<fieldset data-answer='));
        }
    }

    public function test_print_booklets_preserve_all_pages_and_return_to_theory(): void
    {
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            foreach (['repetisjon' => 6, 'prove' => 10] as $booklet => $pages) {
                $response = $this->get('/'.$prison.'/laer-noe-nytt/teoriprove-klasse-b/'.$booklet.'/utskrift?return_to=%2Fquiz')
                    ->assertOk()
                    ->assertSee('href="/laer-noe-nytt/teoriprove-klasse-b?prison='.$prison.'"', false)
                    ->assertSee('const returnUrl = "/laer-noe-nytt/teoriprove-klasse-b?prison='.$prison.'";', false)
                    ->assertSee("window.addEventListener('afterprint'", false)
                    ->assertSee('window.location.replace(returnUrl)', false)
                    ->assertSee('window.print()', false)
                    ->assertSee('Tilbake til teoriprøven')
                    ->assertSee('Skriv ut');
                $this->assertSame($pages, substr_count($response->getContent(), 'class="learning-booklet-page"'));
                for ($page = 1; $page <= $pages; $page++) {
                    $this->assertFileExists(public_path('images/learning/'.$booklet.'/side-'.$page.'.svg'));
                }
            }
        }
    }

    public function test_existing_pdfs_and_removed_pages(): void
    {
        foreach (['repetisjonshefte-klasse-b.pdf', 'teoriprovehefte-klasse-b.pdf'] as $pdf) {
            $this->assertStringStartsWith('%PDF-', file_get_contents(public_path('pdf/'.$pdf)));
        }
        foreach (['hverdagsliv/budsjett', 'hverdagsliv/nettsvindel', 'kropp-og-helse/sovn', 'kunnskap-og-teknologi/gps'] as $path) {
            $this->get('/laer-noe-nytt/'.$path)->assertNotFound();
            $this->get('/laer-noe-nytt/'.$path.'/utskrift')->assertNotFound();
        }
    }

    public function test_homepages_link_to_learning_with_prison_and_car_icon(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            $response = $this->get('/'.$prison)->assertOk();
            $this->assertMatchesRegularExpression(
                '~<a href="[^"]*/laer-noe-nytt\?prison='.$prison.'"[^>]*>\s*<i class="fas fa-car" aria-hidden="true"></i> Lær noe nytt\s*</a>~u',
                $response->getContent()
            );
        }
    }
}
