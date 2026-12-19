<?php

namespace Tests\Unit;

use App\Services\PlannedSiteChangesService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlannedSiteChangesServiceTest extends TestCase
{
    use RefreshDatabase;
    private array $originalThemeConfig;
    private array $originalMourningConfig;
    private array $originalTimedConfigs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalThemeConfig = config('front_page_themes');
        $this->originalMourningConfig = config('mourning_flag');
        $this->originalTimedConfigs = [
            'activities' => config('activities'),
            'fangenytt' => config('fangenytt'),
            'weekly_football_tv' => config('weekly_football_tv'),
            'podcast_recommendation' => config('podcast_recommendation'),
            'nations_league_badge' => config('nations_league_badge'),
            'tidsfordriv' => config('tidsfordriv'),
            'trust_recommendation' => config('trust_recommendation'),
        ];

        config([
            'activities.published_at' => null,
            'fangenytt.published_at' => null,
            'weekly_football_tv.published_at' => null,
            'podcast_recommendation.published_at' => null,
            'nations_league_badge.starts_at' => null,
            'tidsfordriv.published_at' => null,
            'trust_recommendation.starts_at' => null,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        config(['front_page_themes' => $this->originalThemeConfig]);
        config(['mourning_flag' => $this->originalMourningConfig]);
        foreach ($this->originalTimedConfigs as $key => $value) {
            config([$key => $value]);
        }

        parent::tearDown();
    }

    public function testItCombinesAndChronologicallySortsFutureMourningAndThemeChanges(): void
    {
        config([
            'mourning_flag.enabled' => true,
            'mourning_flag.from' => '2026-08-28',
            'mourning_flag.until' => '2026-09-09',
            'mourning_flag.funeral_date' => '2026-09-09',
            'front_page_themes.active' => null,
        ]);

        $changes = app(PlannedSiteChangesService::class)->upcoming(
            Carbon::parse('2026-09-08 12:00:00', 'Europe/Oslo')
        );

        $nonDailyChanges = array_values(array_filter($changes, fn (array $change) => $change['type'] !== 'daily-word'));

        $this->assertSame(['2026-09-09', '2026-09-10', '2026-09-16'], array_map(
            fn (array $change) => $change['date']->toDateString(),
            array_slice($nonDailyChanges, 0, 3)
        ));
        $this->assertSame(['mourning', 'mourning', 'theme'], array_column(array_slice($nonDailyChanges, 0, 3), 'type'));
        $this->assertSame('Tidlig høst → Høst', $nonDailyChanges[2]['description']);
    }

    public function testItFiltersPassedChangesAndExposesManualThemeStatus(): void
    {
        config([
            'mourning_flag.enabled' => true,
            'mourning_flag.from' => '2026-08-28',
            'mourning_flag.until' => '2026-09-09',
            'mourning_flag.funeral_date' => '2026-09-09',
            'front_page_themes.active' => 'jul',
        ]);

        $service = app(PlannedSiteChangesService::class);
        $changes = $service->upcoming(Carbon::parse('2026-09-09 12:00:00', 'Europe/Oslo'));

        $this->assertSame('2026-09-10', $changes[0]['date']->toDateString());
        $this->assertNotContains('2026-09-09', array_map(fn (array $change) => $change['date']->toDateString(), $changes));
        $this->assertSame('Jul', $service->manualTheme()['name']);
    }

    public function testItListsClockReminderVisibilityTextAndRemovalUsingOsloTransitions(): void
    {
        $changes = app(PlannedSiteChangesService::class)->upcoming(
            Carbon::parse('2026-10-23 12:00:00', 'Europe/Oslo')
        );
        $clockChanges = array_values(array_filter($changes, fn (array $change) => $change['type'] === 'clock-change'));

        $this->assertSame([
            'Påminnelse om å stille klokken vises',
            'Teksten i klokkepåminnelsen endres',
            'Påminnelse om å stille klokken skjules',
        ], array_column(array_slice($clockChanges, 0, 3), 'title'));
        $this->assertSame([
            '2026-10-24 00:00',
            '2026-10-25 02:00',
            '2026-10-25 13:00',
        ], array_map(fn (array $change) => $change['date']->format('Y-m-d H:i'), array_slice($clockChanges, 0, 3)));
    }

    public function testItListsDailyWordsWithTheSharedRotationButSkipsClockOverrideDays(): void
    {
        $from = Carbon::parse('2026-10-23 12:00:00', 'Europe/Oslo');
        $changes = app(PlannedSiteChangesService::class)->upcoming($from);
        $dailyWords = array_values(array_filter($changes, fn (array $change) => $change['type'] === 'daily-word'));

        $this->assertSame('2026-10-25 13:00', $dailyWords[0]['date']->format('Y-m-d H:i'));
        $this->assertSame(
            app(\App\Services\DailyWordService::class)->forDate(Carbon::parse('2026-10-25', 'Europe/Oslo'))['message'],
            $dailyWords[0]['description']
        );
        $this->assertSame('Dagens ord', $dailyWords[0]['title']);
        $this->assertNotContains('2026-10-24', array_map(fn (array $change) => $change['date']->toDateString(), $dailyWords));
        $this->assertSame(1, count(array_filter($dailyWords, fn (array $change) => $change['date']->toDateString() === '2026-10-25')));
    }

    public function testCalendarReturnIsListedUntilTheOsloNewYear(): void
    {
        $service = app(PlannedSiteChangesService::class);
        $before = $service->upcoming(Carbon::parse('2026-12-31 22:59:59', 'UTC'));
        $after = $service->upcoming(Carbon::parse('2026-12-31 23:00:00', 'UTC'));
        $calendar = array_values(array_filter($before, fn (array $change) => $change['title'] === 'Kalenderknappen flyttes tilbake'));

        $this->assertCount(1, $calendar);
        $this->assertSame('2027-01-01 00:00 Europe/Oslo', $calendar[0]['date']->format('Y-m-d H:i e'));
        $this->assertNotContains('Kalenderknappen flyttes tilbake', array_column($after, 'title'));
    }

    public function testRecommendationUsesConfiguredWindowAndFiltersEachBoundary(): void
    {
        config(['trust_recommendation.starts_at' => '2027-01-04 00:00:00', 'trust_recommendation.duration_days' => 15]);
        $service = app(PlannedSiteChangesService::class);
        $events = fn ($time) => array_values(array_filter($service->upcoming(Carbon::parse($time, 'Europe/Oslo')), fn ($change) => str_contains($change['description'], 'Tillit er beredskap')));

        $before = $events('2027-01-03 23:59:59');
        $this->assertSame(['Anbefalingen vises', 'Anbefalingen skjules'], array_column($before, 'title'));
        $this->assertSame(['2027-01-04 00:00 Europe/Oslo', '2027-01-19 00:00 Europe/Oslo'], array_map(fn ($change) => $change['date']->format('Y-m-d H:i e'), $before));
        $this->assertCount(1, $events('2027-01-04 00:00:00'));
        $this->assertCount(0, $events('2027-01-19 00:00:00'));

        config(['trust_recommendation.starts_at' => '2027-02-01 08:00:00', 'trust_recommendation.duration_days' => 3]);
        $this->assertSame(['2027-02-01 08:00', '2027-02-04 08:00'], array_map(fn ($change) => $change['date']->format('Y-m-d H:i'), $events('2027-01-31')));
    }

    public function testTidsfordrivAndFangenyttBadgeChangesUseTheirActualSources(): void
    {
        config(['tidsfordriv.published_at' => '2026-10-24 17:00:00', 'app.timezone' => 'Europe/Oslo']);
        \App\FangenyttIssue::create(['number' => 20, 'original_url' => 'https://example.com/20.pdf', 'local_file' => '20.pdf', 'cover_file' => '20.jpg', 'status' => 'published', 'source' => 'test', 'published_locally_at' => '2026-10-25 10:00:00']);
        $changes = app(PlannedSiteChangesService::class)->upcoming(Carbon::parse('2026-10-24 12:00', 'Europe/Oslo'));
        foreach (['Tidsfordriv' => ['2026-10-24 17:00', '2026-11-07 17:00'], 'Fangenytt' => ['2026-10-25 10:00', '2026-11-01 10:00']] as $name => $expected) {
            $events = array_values(array_filter($changes, fn ($change) => str_starts_with($change['description'], $name.' ')));
            $this->assertSame($expected, array_map(fn ($change) => $change['date']->format('Y-m-d H:i'), $events));
        }
    }

    public function testRegisteredTimedElementIsIncludedWithoutChangingTheService(): void
    {
        config([
            'example_window.starts_at' => '2027-02-01 12:00:00',
            'example_window.days' => 2,
            'planned_timed_elements' => [[
                'start' => 'example_window.starts_at', 'days_config' => 'example_window.days',
                'name' => 'Eksempel', 'element' => 'Kortet',
            ]],
        ]);
        $changes = app(PlannedSiteChangesService::class)->upcoming(Carbon::parse('2027-01-31', 'Europe/Oslo'));
        $events = array_values(array_filter($changes, fn ($change) => str_starts_with($change['description'], 'Eksempel ')));
        $this->assertSame(['Kortet vises', 'Kortet skjules'], array_column($events, 'title'));
        $this->assertSame(['2027-02-01 12:00', '2027-02-03 12:00'], array_map(fn ($change) => $change['date']->format('Y-m-d H:i'), $events));
    }

    public function testItUsesTheSamePublicationWindowForVisibleElementsAndRemovesPassedEvents(): void
    {
        config(['activities.published_at' => '2026-10-25 09:00:00']);

        $service = app(PlannedSiteChangesService::class);
        $before = $service->upcoming(Carbon::parse('2026-10-24 12:00:00', 'Europe/Oslo'));
        $after = $service->upcoming(Carbon::parse('2026-11-09 12:00:00', 'Europe/Oslo'));

        $this->assertContains('Nyhet-merket vises', array_column($before, 'title'));
        $this->assertContains('Nyhet-merket skjules', array_column($before, 'title'));
        $this->assertNotContains('Spillforslag blir synlig automatisk.', array_column($after, 'description'));
    }
}
