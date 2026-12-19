<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Tests\TestCase;

class MonthCalendarTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function testCalendarChoicePageIsAvailable()
    {
        $response = $this->get('/manedskalender');

        $response
            ->assertStatus(200)
            ->assertSee('Månedskalender – For utskrift')
            ->assertSee('Denne måneden')
            ->assertSee('Resten av året');
    }

    public function testCurrentMonthCalendarOnlyShowsCurrentMonth()
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 12, 12, 0, 0, 'Europe/Oslo'));

        $response = $this->get('/manedskalender/utskrift?periode=current_month');

        $response
            ->assertStatus(200)
            ->assertSee('Juli 2026')
            ->assertDontSee('August 2026')
            ->assertDontSee('Skriv ut kalender')
            ->assertSee('Generert fra Innsatt.no');
    }

    public function testRestOfYearCalendarShowsThroughDecember()
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 12, 12, 0, 0, 'Europe/Oslo'));

        $response = $this->get('/manedskalender/utskrift?periode=rest_of_year');

        $response
            ->assertStatus(200)
            ->assertSee('November 2026')
            ->assertSee('Desember 2026')
            ->assertDontSee('Januar 2027');
    }

    public function testCalendarShowsNorwegianHolidays()
    {
        Carbon::setTestNow(Carbon::create(2024, 3, 12, 12, 0, 0, 'Europe/Oslo'));

        $response = $this->get('/manedskalender/utskrift?periode=current_month');

        $response
            ->assertStatus(200)
            ->assertSee('Mars 2024')
            ->assertSee('Skjærtorsdag')
            ->assertSee('Langfredag')
            ->assertSee('1. påskedag');
    }

    public function testCalendarShowsFixedNorwegianHolidaysForRestOfYear()
    {
        Carbon::setTestNow(Carbon::create(2026, 5, 12, 12, 0, 0, 'Europe/Oslo'));

        $response = $this->get('/manedskalender/utskrift?periode=rest_of_year');

        $response
            ->assertStatus(200)
            ->assertSee('Grunnlovsdag')
            ->assertSee('1. juledag')
            ->assertSee('2. juledag');
    }

    public function testCalendarHandlesLeapYear()
    {
        Carbon::setTestNow(Carbon::create(2024, 2, 12, 12, 0, 0, 'Europe/Oslo'));

        $response = $this->get('/manedskalender/utskrift?periode=current_month');

        $response
            ->assertStatus(200)
            ->assertSee('Februar 2024')
            ->assertSee('29');
    }

    public function testCalendarPeriodIsValidated()
    {
        $response = $this->from('/manedskalender')
            ->get('/manedskalender/utskrift?periode=hele_tiden');

        $response
            ->assertRedirect('/manedskalender')
            ->assertSessionHasErrors('periode');
    }

    public function test_print_flow_preserves_prison_and_period_for_both_choices(): void
    {
        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            foreach (['current_month', 'rest_of_year'] as $period) {
                $source = '/manedskalender?prison='.$prison.'&periode='.$period;
                $this->get($source)->assertOk()
                    ->assertSee('name="prison" value="'.$prison.'"', false)
                    ->assertSee('value="'.$period.'" checked', false);

                $this->get('/manedskalender/utskrift?'.http_build_query([
                    'prison' => $prison, 'periode' => $period, 'return_to' => $source,
                ]))->assertOk()
                    ->assertSee('const returnUrl = '.json_encode($source, JSON_UNESCAPED_SLASHES).';', false)
                    ->assertSee("window.addEventListener('beforeprint'", false)
                    ->assertSee("window.addEventListener('afterprint'", false)
                    ->assertSee('if (!printStarted || returned) return;', false)
                    ->assertSee('window.location.replace(returnUrl);', false)
                    ->assertSee("window.addEventListener('load', () => { window.print(); }", false)
                    ->assertDontSee('onclick="window.print()"', false);

                $this->get('/manedskalender/utskrift?'.http_build_query(['prison' => $prison, 'periode' => $period]))
                    ->assertOk()->assertSee('const returnUrl = "/manedskalender?periode='.$period.'&prison='.$prison.'";', false);
            }
        }
    }

    public function test_custom_period_includes_each_month_across_year_boundary(): void
    {
        $response = $this->get('/manedskalender/utskrift?periode=custom&fra=2026-11&til=2027-02');

        $response->assertOk()->assertSeeInOrder(['November 2026', 'Desember 2026', 'Januar 2027', 'Februar 2027'])
            ->assertDontSee('Oktober 2026')->assertDontSee('Mars 2027')
            ->assertSee('page-break-after: always;', false);
        $this->assertSame(4, substr_count($response->getContent(), '<section class="calendar-month-page">'));

        $single = $this->get('/manedskalender/utskrift?periode=custom&fra=2024-02&til=2024-02')->assertOk()->assertSee('Februar 2024')->assertSee('29');
        $this->assertSame(1, substr_count($single->getContent(), '<section class="calendar-month-page">'));
    }

    public function test_custom_period_is_validated(): void
    {
        foreach ([
            ['fra' => '2027-01', 'til' => '2026-12'],
            ['fra' => '2026-13', 'til' => '2027-01'],
            ['fra' => '2026-01', 'til' => '2027-00'],
            ['fra' => '', 'til' => '2027-01'],
            ['fra' => '1969-12', 'til' => '2027-01'],
            ['fra' => '2026-01', 'til' => '2100-01'],
        ] as $input) {
            $this->from('/manedskalender?prison=ilseng')->get('/manedskalender/utskrift?'.http_build_query(['periode' => 'custom'] + $input))
                ->assertRedirect('/manedskalender?prison=ilseng')->assertSessionHasErrors();
        }
    }

    public function test_custom_period_defaults_and_return_context_for_all_prisons(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 12, 12, 0, 0, 'Europe/Oslo'));
        $this->get('/manedskalender')->assertOk()->assertSee('Valgfri periode')
            ->assertSee('name="fra" min="1970-01" max="2099-12" value="2026-07"', false);

        foreach (['ringerike', 'ilseng', 'kongsvinger'] as $prison) {
            $parameters = ['prison' => $prison, 'periode' => 'custom', 'fra' => '2026-12', 'til' => '2027-02'];
            $source = '/manedskalender?'.http_build_query($parameters);
            $this->get($source)->assertOk()->assertSee('value="custom" checked', false)
                ->assertSee('name="fra" min="1970-01" max="2099-12" value="2026-12"', false)
                ->assertSee('name="til" min="1970-01" max="2099-12" value="2027-02"', false);
            $this->get('/manedskalender/utskrift?'.http_build_query($parameters + ['return_to' => $source]))
                ->assertOk()->assertSee('const returnUrl = '.json_encode($source, JSON_UNESCAPED_SLASHES).';', false)
                ->assertSee("window.addEventListener('load', () => { window.print(); }", false)
                ->assertSee("window.addEventListener('afterprint'", false)
                ->assertSee('window.location.replace(returnUrl);', false);
            $fallback = '/manedskalender?'.http_build_query(['periode' => 'custom', 'fra' => '2026-12', 'til' => '2027-02', 'prison' => $prison]);
            $this->get('/manedskalender/utskrift?'.http_build_query($parameters))->assertOk()
                ->assertSee('const returnUrl = '.json_encode($fallback, JSON_UNESCAPED_SLASHES).';', false);
        }
    }

    public function test_future_holidays_have_correct_dates_names_and_red_marking(): void
    {
        $expected = [
            2027 => [
                '01-01' => '1. nyttårsdag', '03-21' => 'Palmesøndag', '03-25' => 'Skjærtorsdag',
                '03-26' => 'Langfredag', '03-28' => '1. påskedag', '03-29' => '2. påskedag',
                '05-01' => 'Arbeidernes dag', '05-06' => 'Kristi himmelfartsdag', '05-16' => '1. pinsedag',
                '05-17' => 'Grunnlovsdag / 2. pinsedag', '12-25' => '1. juledag', '12-26' => '2. juledag',
            ],
            2028 => [
                '01-01' => '1. nyttårsdag', '04-09' => 'Palmesøndag', '04-13' => 'Skjærtorsdag',
                '04-14' => 'Langfredag', '04-16' => '1. påskedag', '04-17' => '2. påskedag',
                '05-01' => 'Arbeidernes dag', '05-17' => 'Grunnlovsdag', '05-25' => 'Kristi himmelfartsdag',
                '06-04' => '1. pinsedag', '06-05' => '2. pinsedag', '12-25' => '1. juledag', '12-26' => '2. juledag',
            ],
        ];

        foreach ($expected as $year => $days) {
            $holidays = app(\App\Http\Controllers\MonthCalendarController::class)->norwegianHolidays($year);
            $html = $this->get('/manedskalender/utskrift?periode=custom&fra='.$year.'-01&til='.$year.'-12')
                ->assertOk()->assertSee('.calendar-holiday .calendar-day-number {', false)->assertSee('color: #7a1f1f;', false)->getContent();
            preg_match_all('/<section class="calendar-month-page">(.*?)<\/section>/s', $html, $sections);

            foreach ($days as $date => $name) {
                $this->assertSame($name, $holidays[$year.'-'.$date]);
                [$month, $day] = explode('-', $date);
                $pattern = '/<td class="[^"]*calendar-holiday[^"]*">\s*<span class="calendar-day-number">'.(int) $day.'<\/span>\s*<span class="calendar-holiday-name">'.preg_quote($name, '/').'<\/span>/u';
                $this->assertMatchesRegularExpression($pattern, $sections[1][(int) $month - 1], $year.'-'.$date);
            }
            $this->assertMatchesRegularExpression('/<td class="[^"]*calendar-holiday[^"]*">\s*<span class="calendar-day-number">'.($year === 2027 ? '7' : '5').'<\/span>/u', $sections[1][2]);
        }

        $this->get('/manedskalender/utskrift?periode=custom&fra=2027-12&til=2028-01')
            ->assertOk()->assertSeeInOrder(['Desember 2027', '1. juledag', '2. juledag', 'Januar 2028', '1. nyttårsdag']);
    }
}
