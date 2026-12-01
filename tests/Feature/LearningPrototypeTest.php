<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LearningPrototypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_learning_index_shows_categories_and_example_sheets(): void
    {
        $this->get(route('learning.index'))
            ->assertOk()
            ->assertSee('Lær noe nytt')
            ->assertSee('Hverdagsliv og samfunn')
            ->assertSee('Kropp og helse')
            ->assertSee('Kunnskap og teknologi')
            ->assertSee('Et enkelt budsjett')
            ->assertSee('Søvn: kroppens vedlikeholdstid');
    }

    public function test_learning_sheet_has_readable_content_and_print_link(): void
    {
        $this->get(route('learning.show', ['hverdagsliv', 'budsjett']))
            ->assertOk()
            ->assertSee('Dette lærer du')
            ->assertSee('Kort forklart')
            ->assertSee('Visste du at')
            ->assertSee('Test deg selv')
            ->assertSee('Vil du lære mer?')
            ->assertSee('learning-figure--budget', false)
            ->assertSee(route('learning.print', ['hverdagsliv', 'budsjett']), false);
    }

    public function test_driving_theory_materials_are_linked(): void
    {
        $pdf = 'pdf/teoriprovehefte-klasse-b.pdf';
        $revisionPdf = 'pdf/repetisjonshefte-klasse-b.pdf';

        $this->get(route('learning.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'href="'.asset($revisionPdf).'">Les før teoriprøven – klasse B (PDF)',
                'href="'.route('learning.driving-theory').'">Ta øvingsprøven – klasse B',
                'href="'.asset($pdf).'">Skriv ut øvingsprøven (PDF)',
            ], false);

        $response = $this->get(route('learning.driving-theory'))
            ->assertOk()
            ->assertSee('Vis fasit og forklaringer')
            ->assertSee('href="'.asset($revisionPdf).'">Les før teoriprøven – klasse B (PDF)', false)
            ->assertSee(asset($pdf), false);

        $this->assertSame(45, substr_count($response->getContent(), '<fieldset data-answer='));
        $this->assertFileExists(public_path($pdf));
        $this->assertFileExists(public_path($revisionPdf));
    }

    public function test_each_prototype_sheet_has_an_illustration_and_at_least_five_questions(): void
    {
        $sheets = [
            ['hverdagsliv', 'budsjett', 'learning-figure--budget'],
            ['hverdagsliv', 'nettsvindel', 'learning-figure--scam'],
            ['kropp-og-helse', 'sovn', 'learning-figure--sleep'],
            ['kunnskap-og-teknologi', 'gps', 'learning-figure--gps'],
        ];

        foreach ($sheets as [$category, $sheet, $figureClass]) {
            $response = $this->get(route('learning.show', [$category, $sheet]))
                ->assertOk()
                ->assertSee($figureClass, false)
                ->assertSee('Test deg selv');

            $this->assertGreaterThanOrEqual(5, substr_count($response->getContent(), '<li>'));
        }
    }

    public function test_print_view_excludes_site_navigation_and_has_print_action(): void
    {
        $this->get(route('learning.print', ['kunnskap-og-teknologi', 'gps']))
            ->assertOk()
            ->assertSee('GPS: slik finner telefonen veien')
            ->assertSee('learning-figure--gps', false)
            ->assertSee('Skriv ut')
            ->assertSee("window.addEventListener('afterprint'", false)
            ->assertSee('if (!printStarted || returned) return;', false)
            ->assertSee('const returnUrl = "/laer-noe-nytt/kunnskap-og-teknologi/gps";', false)
            ->assertSee('window.location.replace(returnUrl)', false)
            ->assertSee('window.print()', false)
            ->assertSee('{ once: true }', false)
            ->assertDontSee('INNSATT.NO');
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

    public function test_unknown_learning_sheet_returns_not_found(): void
    {
        $this->get('/laer-noe-nytt/ukjent/ark')->assertNotFound();
    }
}
