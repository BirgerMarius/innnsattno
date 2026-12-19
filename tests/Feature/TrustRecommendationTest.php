<?php

namespace Tests\Feature;

use App\ProfessionalResource;
use App\ResourceCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TrustRecommendationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_recommendation_uses_oslo_time_on_all_prison_front_pages(): void
    {
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            foreach ([
                '2027-01-03 23:59:59' => false,
                '2027-01-04 00:00:00' => true,
                '2027-01-18 23:59:59' => true,
                '2027-01-19 00:00:00' => false,
            ] as $time => $visible) {
                Carbon::setTestNow(Carbon::parse($time, 'Europe/Oslo'));
                $response = $this->get('/'.$prison)->assertOk();
                if ($visible) {
                    $response->assertSee('trust-recommendation-title', false)
                        ->assertSee('Tillit er beredskap')
                        ->assertSee('Bente Holm')
                        ->assertSee('https://benteholm.com/2026/12/19/tillit-er-beredskap/', false)
                        ->assertSeeInOrder(['front-page-date', 'trust-recommendation-title', 'prison-actions']);
                } else {
                    $response->assertDontSee('trust-recommendation-title', false);
                }
            }
        }
    }

    public function test_preview_override_is_only_available_in_local_environment(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-03 12:00:00', 'Europe/Oslo'));
        $this->get('/ringerike?forhandsvis=tillit')->assertOk()->assertDontSee('trust-recommendation-title', false);
        $this->app['env'] = 'production';
        $this->get('/ringerike?forhandsvis=tillit')->assertOk()->assertDontSee('trust-recommendation-title', false);
        $this->app['env'] = 'local';
        $this->get('/ringerike?forhandsvis=tillit')->assertOk()->assertSee('trust-recommendation-title', false);
        $this->app['env'] = 'testing';
    }

    public function test_resource_remains_available_after_front_page_promotion(): void
    {
        $category = ResourceCategory::create(['name' => 'Fagstoff', 'slug' => 'fagstoff', 'is_active' => true]);
        ProfessionalResource::create([
            'category_id' => $category->id,
            'title' => 'Tillit er beredskap',
            'url' => 'https://benteholm.com/2026/12/19/tillit-er-beredskap/',
            'status' => ProfessionalResource::STATUS_PUBLISHED,
            'media_type' => 'article',
        ]);

        Carbon::setTestNow(Carbon::parse('2027-01-19 00:00:00', 'Europe/Oslo'));
        $response = $this->get('/fagstoff')->assertOk()->assertSee('Tillit er beredskap')
            ->assertSee('https://benteholm.com/2026/12/19/tillit-er-beredskap/', false);
        $this->assertSame(1, substr_count($response->getContent(), 'Tillit er beredskap'));
    }
}
