<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LearningPrototypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_learning_index_shows_driving_materials_in_order(): void
    {
        $this->get(route('learning.index'))
            ->assertOk()
            ->assertSee('Lær noe nytt')
            ->assertSee('Førerkort klasse B')
            ->assertDontSee('Prototype')
            ->assertDontSee('Hverdagsliv og samfunn')
            ->assertSeeInOrder([
                'href="'.asset('pdf/repetisjonshefte-klasse-b.pdf').'">Les før teoriprøven – klasse B (PDF)',
                'href="'.route('learning.driving-theory').'">Ta øvingsprøven – klasse B',
                'href="'.asset('pdf/teoriprovehefte-klasse-b.pdf').'">Skriv ut øvingsprøven (PDF)',
            ], false);
    }

    public function test_driving_theory_and_pdfs_are_available(): void
    {
        $response = $this->get(route('learning.driving-theory'))
            ->assertOk()
            ->assertSee('Vis fasit og forklaringer')
            ->assertSee('href="'.route('learning.index').'"', false)
            ->assertDontSee('Hverdagsliv og samfunn');

        $this->assertSame(45, substr_count($response->getContent(), '<fieldset data-answer='));
        foreach (['repetisjonshefte-klasse-b.pdf', 'teoriprovehefte-klasse-b.pdf'] as $pdf) {
            $path = public_path('pdf/'.$pdf);
            $this->assertFileExists($path);
            $this->assertStringStartsWith('%PDF-', file_get_contents($path));
        }
    }

    public function test_old_learning_pages_and_print_routes_return_not_found(): void
    {
        foreach (['hverdagsliv/budsjett', 'hverdagsliv/nettsvindel', 'kropp-og-helse/sovn', 'kunnskap-og-teknologi/gps'] as $path) {
            $this->get('/laer-noe-nytt/'.$path)->assertNotFound();
            $this->get('/laer-noe-nytt/'.$path.'/utskrift')->assertNotFound();
        }
    }

    public function test_homepage_marks_learning_prototype_as_under_development(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        $this->get(route('tv'))
            ->assertOk()
            ->assertSee('Lær noe nytt')
            ->assertSee('aria-label="Under utvikling"', false)
            ->assertSeeInOrder(['Lær noe nytt', 'Under utvikling']);
    }
}
