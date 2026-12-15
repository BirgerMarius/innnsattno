<?php

namespace Tests\Feature;

use App\Services\FlagDayService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FlagDayTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['mourning_flag.enabled' => false]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function testOrdinaryDayShowsLinkedNextFlagDayWithoutTodayFlags(): void
    {
        Carbon::setTestNow('2026-07-28 12:00:00 Europe/Oslo');

        $response = $this->get('/tv');

        $response->assertOk();
        $response->assertSee('Neste flaggdag:');
        $response->assertSee('29. juli');
        $response->assertSee('Olsokdagen');
        $response->assertDontSee('I dag:');
        $response->assertDontSee('<span class="front-page-date-item front-page-flag-today">', false);
        $response->assertDontSee('norwegian-flag.svg');
        $response->assertSee(
            'href="'.FlagDayService::OFFICIAL_OVERVIEW_URL.'"',
            false
        );
        $response->assertSee(
            'href="https://snl.no/olsok"',
            false
        );
        $response->assertSee('target="_blank"', false);
        $response->assertSee('rel="noopener noreferrer"', false);
    }

    public function testFlagDayShowsTodayMessageWithLocalFlagsAndLinkedName(): void
    {
        Carbon::setTestNow('2026-07-29 12:00:00 Europe/Oslo');

        $response = $this->get('/tv');

        $response
            ->assertOk()
            ->assertSeeInOrder([
                'class="front-page-flag-icon"',
                'Det er flaggdag i dag:',
                'href="https://snl.no/olsok"',
                'Olsokdagen',
                'class="front-page-flag-icon"',
            ], false)
            ->assertDontSee('Neste flaggdag:');

        $this->assertSame(2, substr_count($response->getContent(), 'src="'.asset('img/norwegian-flag.svg').'"'));
    }

    public function testTodayMarkingIsAbsentDayBeforeAndDayAfterFlagDay(): void
    {
        foreach (['2026-07-28 12:00:00', '2026-07-30 12:00:00'] as $time) {
            Carbon::setTestNow($time.' Europe/Oslo');

            $this->get('/tv')
                ->assertOk()
                ->assertDontSee('Det er flaggdag i dag:')
                ->assertDontSee('<span class="front-page-date-item front-page-flag-today">', false)
                ->assertDontSee('norwegian-flag.svg');
        }
    }

    public function testRoyalBirthdaysUseTheSpecifiedRoyalHousePages(): void
    {
        $flagDays = collect(app(FlagDayService::class)->forYear(2026))->keyBy('name');

        $expected = [
            'H.K.H. Kronprinsesse Ingrid Alexandra' => 'https://www.kongehuset.no/kongehuset/hennes-kongelige-hoyhet-prinsessen/prinsesse-ingrid-alexandras-biografi',
            'Dronning Sonja' => 'https://www.kongehuset.no/kongehuset/hennes-majestet-dronningen/dronning-sonjas-biografi',
            'H.M. Kong Haakon VIII' => 'https://www.kongehuset.no/kongehuset/hans-kongelige-hoyhet-kronprinsen/kronprins-haakons-biografi',
            'H.M. Dronning Mette-Marit' => 'https://www.kongehuset.no/kongehuset/hennes-kongelige-hoyhet-kronprinsessen/kronprinsesse-mette-marits-biografi',
        ];

        foreach ($expected as $name => $url) {
            $this->assertSame($url, $flagDays[$name]['information_url']);
        }
    }

    public function testFormerKingHaraldBirthdayIsNotAnOfficialFlagDay(): void
    {
        $flagDays = collect(app(FlagDayService::class)->forYear(2027));

        $this->assertFalse($flagDays->contains(
            fn (array $flagDay) => $flagDay['date']->toDateString() === '2027-02-21'
        ));
        $this->assertNull($flagDays->firstWhere('name', 'H.M. Kong Harald V'));

        Carbon::setTestNow('2027-02-20 12:00:00 Europe/Oslo');
        $this->get('/tv')->assertDontSee('H.M. Kong Harald V');
        $this->assertNotSame('2027-02-21', app(FlagDayService::class)->overview()['next']['date']->toDateString());
    }

    public function testRoyalBirthdayAgesAreCalculatedFromBirthYearForEachCalendarYear(): void
    {
        $ingridIn2027 = collect(app(FlagDayService::class)->forYear(2027))
            ->firstWhere('name', 'H.K.H. Kronprinsesse Ingrid Alexandra');
        $ingridIn2028 = collect(app(FlagDayService::class)->forYear(2028))
            ->firstWhere('name', 'H.K.H. Kronprinsesse Ingrid Alexandra');
        $newYearsDay = collect(app(FlagDayService::class)->forYear(2027))
            ->firstWhere('name', '1. nyttårsdag');

        $this->assertSame(2004, $ingridIn2027['birth_year']);
        $this->assertSame(23, $ingridIn2027['age']);
        $this->assertSame(24, $ingridIn2028['age']);
        $this->assertArrayNotHasKey('birth_year', $newYearsDay);
        $this->assertArrayNotHasKey('age', $newYearsDay);
    }

    public function testRoyalBirthdayAgeIsShownForNextFlagDay(): void
    {
        Carbon::setTestNow('2027-01-20 12:00:00 Europe/Oslo');

        $this->get('/tv')
            ->assertOk()
            ->assertSeeInOrder([
                'Neste flaggdag:',
                '21. januar',
                'H.K.H. Kronprinsesse Ingrid Alexandra (23 år)',
            ]);
    }

    public function testRoyalBirthdayAgeIsShownOnTheBirthdayInsideTheInformationLink(): void
    {
        Carbon::setTestNow('2027-01-21 12:00:00 Europe/Oslo');

        $this->get('/tv')
            ->assertOk()
            ->assertSeeInOrder([
                'Det er flaggdag i dag:',
                'href="https://www.kongehuset.no/kongehuset/hennes-kongelige-hoyhet-prinsessen/prinsesse-ingrid-alexandras-biografi"',
                'H.K.H. Kronprinsesse Ingrid Alexandra (23 år)',
                '</a>',
            ], false);
    }

    public function testOrdinaryFlagDayDoesNotShowAnAge(): void
    {
        Carbon::setTestNow('2027-01-01 12:00:00 Europe/Oslo');

        $this->get('/tv')
            ->assertOk()
            ->assertSee('1. nyttårsdag')
            ->assertDontSee('1. nyttårsdag (');
    }

    public function testMovingFlagDaysAreCalculatedInALaterCalendarYear(): void
    {
        $flagDays = collect(app(FlagDayService::class)->forYear(2030))->keyBy('name');

        $this->assertSame('2030-04-21', $flagDays['1. påskedag']['date']->toDateString());
        $this->assertSame('2030-06-09', $flagDays['1. pinsedag']['date']->toDateString());
    }

    public function testFlagDayUsesOsloDateWhenServerDateIsStillPreviousDay(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-28 22:30:00', 'UTC'));

        $this->get('/tv')
            ->assertOk()
            ->assertSeeInOrder(['class="front-page-flag-icon"', 'Det er flaggdag i dag:', 'Olsokdagen', 'class="front-page-flag-icon"'], false);
    }

    public function testInformationLinkHasSafeExternalLinkAttributesOnFlagDay(): void
    {
        Carbon::setTestNow('2026-01-21 12:00:00 Europe/Oslo');

        $this->get('/tv')
            ->assertOk()
            ->assertSee(
                'href="https://www.kongehuset.no/kongehuset/hennes-kongelige-hoyhet-prinsessen/prinsesse-ingrid-alexandras-biografi"',
                false
            )
            ->assertSee('target="_blank"', false)
            ->assertSee('rel="noopener noreferrer"', false);
    }

    public function testNextFlagDayIsExcludedFromThreeDistinctFollowingFlagDaysAcrossNewYear(): void
    {
        Carbon::setTestNow('2026-12-24 12:00:00 Europe/Oslo');

        $response = $this->get('/tv');

        $response->assertOk();
        $response->assertSeeInOrder([
            'Neste flaggdag:',
            '25. desember',
            '1. juledag',
            'Kommende flaggdager:',
            '<strong>1. jan. 2027</strong>:',
            'href="https://snl.no/nytt%C3%A5rsdag"',
            '1. nyttårsdag',
            '<strong>21. jan. 2027</strong>:',
            'href="https://www.kongehuset.no/kongehuset/hennes-kongelige-hoyhet-prinsessen/prinsesse-ingrid-alexandras-biografi"',
            'H.K.H. Kronprinsesse Ingrid Alexandra (23 år)',
            '<strong>6. feb. 2027</strong>:',
            'href="https://snl.no/samenes_nasjonaldag"',
            'Samenes nasjonaldag',
        ], false);

        $content = $response->getContent();
        $overview = app(FlagDayService::class)->overview();
        $upcomingDates = array_map(fn (array $flagDay) => $flagDay['date']->toDateString(), $overview['upcoming']);
        $upcomingNames = array_column($overview['upcoming'], 'name');

        $this->assertSame('1. juledag', $overview['next']['name']);
        $this->assertSame(['1. nyttårsdag', 'H.K.H. Kronprinsesse Ingrid Alexandra', 'Samenes nasjonaldag'], $upcomingNames);
        $this->assertSame(['2027-01-01', '2027-01-21', '2027-02-06'], $upcomingDates);
        $this->assertCount(3, array_unique($upcomingDates));
        $this->assertCount(3, array_unique($upcomingNames));
        $this->assertNotContains($overview['next']['date']->toDateString(), $upcomingDates);
        $this->assertNotContains($overview['next']['name'], $upcomingNames);
        $this->assertSame(1, substr_count($content, '>1. juledag<'));
        $this->assertSame(3, substr_count($content, 'class="front-page-upcoming-flag-day"'));
        $this->assertSame(2, substr_count($content, 'class="front-page-upcoming-flag-day-separator"'));
        $this->assertSame(2, substr_count($content, 'aria-hidden="true">|</span>'));
        $this->assertSame(3, preg_match_all(
            '/class="front-page-upcoming-flag-day".*?<a class="front-page-flag-link"\s+href="[^"]+"\s+target="_blank"\s+rel="noopener noreferrer">/s',
            $content
        ));
        $response->assertDontSee('<strong>25. des. 2026</strong>:', false);
        $response->assertDontSee('H.M. Kong Harald V');
    }

    public function testCurrentFlagDayIsExcludedFromThreeDistinctFollowingFlagDaysAcrossNewYear(): void
    {
        Carbon::setTestNow('2026-12-25 12:00:00 Europe/Oslo');

        $response = $this->get('/tv');
        $overview = app(FlagDayService::class)->overview();
        $upcomingDates = array_map(fn (array $flagDay) => $flagDay['date']->toDateString(), $overview['upcoming']);
        $upcomingNames = array_column($overview['upcoming'], 'name');

        $response->assertOk()
            ->assertSeeInOrder([
                'Det er flaggdag i dag:',
                '1. juledag',
                'Kommende flaggdager:',
                '<strong>1. jan. 2027</strong>:',
                '1. nyttårsdag',
                '<strong>21. jan. 2027</strong>:',
                'H.K.H. Kronprinsesse Ingrid Alexandra (23 år)',
                '<strong>6. feb. 2027</strong>:',
                'Samenes nasjonaldag',
            ], false)
            ->assertDontSee('<strong>25. des. 2026</strong>:', false);

        $this->assertTrue($overview['is_flag_day']);
        $this->assertSame('1. juledag', $overview['next']['name']);
        $this->assertSame(['2027-01-01', '2027-01-21', '2027-02-06'], $upcomingDates);
        $this->assertSame(['1. nyttårsdag', 'H.K.H. Kronprinsesse Ingrid Alexandra', 'Samenes nasjonaldag'], $upcomingNames);
        $this->assertCount(3, array_unique($upcomingDates));
        $this->assertCount(3, array_unique($upcomingNames));
        $this->assertNotContains($overview['next']['date']->toDateString(), $upcomingDates);
        $this->assertNotContains($overview['next']['name'], $upcomingNames);
        $this->assertSame(1, substr_count($response->getContent(), '>1. juledag<'));
        $this->assertSame(3, substr_count($response->getContent(), 'class="front-page-upcoming-flag-day"'));
    }

    public function testDisabledMourningFlaggingLeavesTheFrontPageUnchanged(): void
    {
        Carbon::setTestNow('2026-07-28 12:00:00 Europe/Oslo');
        config([
            'mourning_flag.enabled' => false,
            'mourning_flag.from' => '2026-07-28',
            'mourning_flag.until' => '2026-07-28',
        ]);

        $response = $this->get('/tv');

        $response->assertOk()
            ->assertSee('Neste flaggdag:')
            ->assertSee('Olsokdagen')
            ->assertDontSee('H.M. Kong Harald V er død.');
        $this->assertNull(app(FlagDayService::class)->mourningFlagging());
    }

    public function testMourningFlaggingSupportsAnOpenPeriodAndRejectsAnInvalidEndDate(): void
    {
        config([
            'mourning_flag.enabled' => true,
            'mourning_flag.from' => '2026-08-28',
            'mourning_flag.until' => null,
        ]);

        $service = app(FlagDayService::class);

        $this->assertNotNull($service->mourningFlagging(Carbon::parse('2026-08-28', FlagDayService::TIMEZONE)));
        $this->assertNotNull($service->mourningFlagging(Carbon::parse('2026-09-15', FlagDayService::TIMEZONE)));
        $this->assertNull($service->mourningFlagging(Carbon::parse('2026-08-27', FlagDayService::TIMEZONE)));

        config(['mourning_flag.until' => '2026-08-27']);

        $this->assertNull(app(FlagDayService::class)->mourningFlagging());
    }

    public function testMourningFlaggingShowsDuringAnOpenPeriodWithOfficialSource(): void
    {
        $this->configureMourningFlagging('2026-08-28', null);
        Carbon::setTestNow('2026-08-28 12:00:00 Europe/Oslo');

        $this->get('/tv')
            ->assertOk()
            ->assertSee('class="front-page-mourning-flagging"', false)
            ->assertSee('class="front-page-mourning-heading"', false)
            ->assertSee('H.M. Kong Harald V er død.')
            ->assertSee('Norge er i en nasjonal sørgeperiode. Det flagges på halv stang fra statlige bygninger frem til gravferdsdagen.')
            ->assertSee('class="front-page-mourning-message"', false)
            ->assertSee('Offisiell informasjon: Kongehuset.no')
            ->assertSee('href="https://www.kongehuset.no/"', false)
            ->assertSee('target="_blank"', false)
            ->assertSee('rel="noopener noreferrer"', false);
    }

    public function testMourningBannerHasFiniteAttentionAnimationAndSupportsReducedMotion(): void
    {
        $view = file_get_contents(resource_path('views/tv/guide.blade.php'));

        $this->assertStringContainsString('animation: front-page-mourning-attention 2s ease-in-out 4;', $view);
        $this->assertStringContainsString('@keyframes front-page-mourning-attention', $view);
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $view);
        $this->assertStringContainsString('.front-page-mourning-flagging {', $view);
        $this->assertStringContainsString('width: 100%;', $view);
        $this->assertStringContainsString('box-sizing: border-box;', $view);
        $this->assertStringNotContainsString('max-width: 52rem;', $view);
        $this->assertStringContainsString('.front-page-mourning-message {', $view);
        $this->assertStringContainsString('animation: none;', $view);
    }

    public function testMourningFlaggingIsAbsentBeforeAndAfterItsConfiguredDay(): void
    {
        $this->configureMourningFlagging('2026-08-28', '2026-08-28');

        foreach (['2026-08-27 12:00:00', '2026-08-29 12:00:00'] as $time) {
            Carbon::setTestNow($time.' Europe/Oslo');

            $this->get('/tv')
                ->assertOk()
                ->assertDontSee('H.M. Kong Harald V er død.');
        }
    }

    public function testPrincessAstridsFuneralNoticeUsesOfficialFlagInstructions(): void
    {
        config(['mourning_flag.enabled' => true]);
        $service = app(FlagDayService::class);

        $this->assertNull($service->mourningFlagging(Carbon::parse('2026-09-22', FlagDayService::TIMEZONE)));

        $notice = $service->mourningFlagging(Carbon::parse('2026-09-23', FlagDayService::TIMEZONE));
        $this->assertSame('Prinsesse Astrids gravferd er i dag', $notice['title']);
        $this->assertStringContainsString('Ris kirke i Oslo kl. 13.00', $notice['message']);
        $this->assertStringContainsString('halv stang fra morgenen til kl. 14.00', $notice['message']);
        $this->assertStringContainsString('heises det på hel stang', $notice['message']);
        $this->assertSame('Utenriksdepartementet', $notice['source_name']);
        $this->assertStringContainsString('/id3173226/', $notice['source_url']);
        $this->assertTrue($notice['half_staff']);

        $this->assertNull($service->mourningFlagging(Carbon::parse('2026-09-24', FlagDayService::TIMEZONE)));
    }

    public function testMourningFlaggingCoversEveryDayInAConfiguredPeriod(): void
    {
        $this->configureMourningFlagging('2026-08-28', '2026-08-30');
        $service = app(FlagDayService::class);

        foreach (['2026-08-28', '2026-08-29', '2026-08-30'] as $date) {
            $mourning = $service->mourningFlagging(Carbon::parse($date, FlagDayService::TIMEZONE));

            $this->assertNotNull($mourning);
            $this->assertSame('2026-08-28', $mourning['from']->toDateString());
            $this->assertSame('2026-08-30', $mourning['until']->toDateString());
            $this->assertFalse($mourning['half_staff']);
        }
    }

    public function testMourningFlaggingUsesTheOsloDateWhenUtcIsStillOnThePreviousDay(): void
    {
        $this->configureMourningFlagging('2026-08-28', '2026-08-28');
        Carbon::setTestNow(Carbon::parse('2026-08-27 22:30:00', 'UTC'));

        $this->get('/tv')
            ->assertOk()
            ->assertSee('H.M. Kong Harald V er død.');
    }

    public function testMourningNoticeChangesForTheFuneralDayAndEndsAtOsloMidnight(): void
    {
        config([
            'mourning_flag.enabled' => true,
            'mourning_flag.from' => '2026-08-28',
            'mourning_flag.until' => '2026-09-09',
            'mourning_flag.title' => 'H.M. Kong Harald V er død.',
            'mourning_flag.message' => 'Norge er i en nasjonal sørgeperiode. Det flagges på halv stang fra statlige bygninger frem til gravferdsdagen.',
            'mourning_flag.funeral_date' => '2026-09-09',
            'mourning_flag.funeral_title' => 'Kong Haralds gravferd er i dag',
            'mourning_flag.funeral_message' => 'Gravferdsseremonien for H.M. Kong Harald V begynner i Oslo domkirke kl. 13.00. Det flagges på halv stang fram til gravferdsseremonien er avsluttet. Deretter skal flagget heises på hel stang.',
        ]);

        Carbon::setTestNow('2026-09-08 12:00:00 Europe/Oslo');
        $this->get('/tv')
            ->assertOk()
            ->assertSee('H.M. Kong Harald V er død.')
            ->assertDontSee('Kong Haralds gravferd er i dag');

        Carbon::setTestNow('2026-09-08 22:30:00 UTC');
        $this->get('/tv')
            ->assertOk()
            ->assertSee('Kong Haralds gravferd er i dag')
            ->assertSee('Gravferdsseremonien for H.M. Kong Harald V begynner i Oslo domkirke kl. 13.00. Det flagges på halv stang fram til gravferdsseremonien er avsluttet. Deretter skal flagget heises på hel stang.')
            ->assertDontSee('H.M. Kong Harald V er død.');

        Carbon::setTestNow('2026-09-09 22:00:00 UTC');
        $this->get('/tv')
            ->assertOk()
            ->assertDontSee('H.M. Kong Harald V er død.')
            ->assertDontSee('Kong Haralds gravferd er i dag');
    }

    public function testMourningFlaggingDoesNotAffectOrdinaryNextOrUpcomingFlagDays(): void
    {
        $this->configureMourningFlagging('2026-07-28', '2026-07-28');
        Carbon::setTestNow('2026-07-28 12:00:00 Europe/Oslo');

        $overview = app(FlagDayService::class)->overview();

        $this->assertSame('Olsokdagen', $overview['next']['name']);
        $this->assertFalse($overview['is_flag_day']);
        $this->assertSame(['H.M. Dronning Mette-Marit', '1. juledag', '1. nyttårsdag'], array_column($overview['upcoming'], 'name'));
    }

    public function testMourningAndOrdinaryFlagDayAreBothShownWhenTheyCoincide(): void
    {
        $this->configureMourningFlagging('2026-07-29', '2026-07-29');
        Carbon::setTestNow('2026-07-29 12:00:00 Europe/Oslo');

        $this->get('/tv')
            ->assertOk()
            ->assertSee('H.M. Kong Harald V er død.')
            ->assertSee('Det er flaggdag i dag:')
            ->assertSee('Olsokdagen');
    }

    public function testTodayPageShowsMourningFlaggingOnlyForSelectedDatesWithinThePeriod(): void
    {
        $this->configureMourningFlagging('2026-08-28', '2026-08-30');

        $this->get('/dagen-i-dag/2026-08-29')
            ->assertOk()
            ->assertSee('H.M. Kong Harald V er død.');

        $this->get('/dagen-i-dag/2026-08-31')
            ->assertOk()
            ->assertDontSee('H.M. Kong Harald V er død.');
    }

    public function testUpcomingMourningChangesIncludeFuneralViewAndRemoval(): void
    {
        $this->configureMourningFlagging('2026-08-28', '2026-09-09');
        config(['mourning_flag.funeral_date' => '2026-09-09']);

        $changes = app(FlagDayService::class)->upcomingMourningChanges(
            Carbon::parse('2026-09-08 12:00:00', FlagDayService::TIMEZONE)
        );

        $this->assertSame(['2026-09-09', '2026-09-10'], array_map(
            fn (array $change) => $change['date']->toDateString(),
            $changes
        ));
        $this->assertSame('Sørgeboksen bytter til gravferdsvisning', $changes[0]['title']);
        $this->assertSame('Sørgeboksen fjernes', $changes[1]['title']);
    }

    public function testUpcomingMourningChangesExcludeEventsThatHavePassedInOslo(): void
    {
        $this->configureMourningFlagging('2026-08-28', '2026-09-09');
        config(['mourning_flag.funeral_date' => '2026-09-09']);

        $changes = app(FlagDayService::class)->upcomingMourningChanges(
            Carbon::parse('2026-09-09 21:30:00', 'UTC')
        );

        $this->assertSame(['2026-09-10'], array_map(
            fn (array $change) => $change['date']->toDateString(),
            $changes
        ));
        $this->assertSame('Sørgeboksen fjernes', $changes[0]['title']);
    }

    private function configureMourningFlagging(string $from, ?string $until): void
    {
        config([
            'mourning_flag.enabled' => true,
            'mourning_flag.from' => $from,
            'mourning_flag.until' => $until,
            'mourning_flag.source_url' => 'https://www.kongehuset.no/',
            'mourning_flag.source_name' => 'Kongehuset.no',
            'mourning_flag.title' => 'H.M. Kong Harald V er død.',
            'mourning_flag.message' => 'Norge er i en nasjonal sørgeperiode. Det flagges på halv stang fra statlige bygninger frem til gravferdsdagen.',
            'mourning_flag.half_staff' => false,
        ]);
    }
}
