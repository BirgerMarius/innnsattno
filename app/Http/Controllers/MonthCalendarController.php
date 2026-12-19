<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;

class MonthCalendarController extends Controller
{
    private const PERIOD_CURRENT_MONTH = 'current_month';
    private const PERIOD_REST_OF_YEAR = 'rest_of_year';
    private const PERIOD_CUSTOM = 'custom';

    public function index(Request $request)
    {
        return view('calendar.index', [
            'defaultPeriod' => in_array($request->query('periode'), [self::PERIOD_CURRENT_MONTH, self::PERIOD_REST_OF_YEAR, self::PERIOD_CUSTOM], true)
                ? $request->query('periode') : self::PERIOD_CURRENT_MONTH,
            'defaultMonth' => now(config('app.timezone'))->format('Y-m'),
        ]);
    }

    public function print(Request $request)
    {
        $validated = $request->validate([
            'periode' => 'required|in:' . self::PERIOD_CURRENT_MONTH . ',' . self::PERIOD_REST_OF_YEAR . ',' . self::PERIOD_CUSTOM,
            'fra' => ['exclude_unless:periode,custom', 'required', 'date_format:Y-m', 'regex:/^(19[7-9][0-9]|20[0-9]{2})-(0[1-9]|1[0-2])$/'],
            'til' => ['exclude_unless:periode,custom', 'required', 'date_format:Y-m', 'regex:/^(19[7-9][0-9]|20[0-9]{2})-(0[1-9]|1[0-2])$/', 'after_or_equal:fra'],
        ]);

        $today = now(config('app.timezone'))->startOfDay();
        $month = $validated['periode'] === self::PERIOD_CUSTOM
            ? Carbon::createFromFormat('!Y-m', $validated['fra'], config('app.timezone'))
            : $today->copy()->startOfMonth();
        $endMonth = $validated['periode'] === self::PERIOD_CUSTOM
            ? Carbon::createFromFormat('!Y-m', $validated['til'], config('app.timezone'))
            : ($validated['periode'] === self::PERIOD_REST_OF_YEAR ? $today->copy()->month(12)->startOfMonth() : $month->copy());

        $months = [];

        while ($month->lessThanOrEqualTo($endMonth)) {
            $months[] = $this->buildMonth($month);
            $month->addMonthNoOverflow();
        }

        return view('calendar.print', [
            'months' => $months,
            'returnParameters' => array_intersect_key($validated, array_flip(['periode', 'fra', 'til'])),
        ]);
    }

    private function buildMonth(Carbon $month): array
    {
        $firstDay = $month->copy()->startOfMonth();
        $lastDay = $month->copy()->endOfMonth();
        $cursor = $firstDay->copy()->startOfWeek(Carbon::MONDAY);
        $lastGridDay = $lastDay->copy()->endOfWeek(Carbon::SUNDAY);
        $holidays = $this->norwegianHolidays((int) $month->year);
        $weeks = [];

        while ($cursor->lessThanOrEqualTo($lastGridDay)) {
            $weekStart = $cursor->copy();
            $days = [];

            for ($i = 0; $i < 7; $i++) {
                $day = $cursor->copy();

                $days[] = [
                    'number' => $day->isSameMonth($month) ? $day->day : null,
                    'isWeekend' => $day->isWeekend(),
                    'isSunday' => $day->dayOfWeek === Carbon::SUNDAY,
                    'holidayName' => $day->isSameMonth($month) ? ($holidays[$day->toDateString()] ?? null) : null,
                ];

                $cursor->addDay();
            }

            $weeks[] = [
                'number' => $weekStart->isoWeek(),
                'days' => $days,
            ];
        }

        return [
            'title' => ucfirst($month->copy()->locale('nb')->translatedFormat('F Y')),
            'weeks' => $weeks,
        ];
    }

    public function norwegianHolidays(int $year): array
    {
        $easterSunday = Carbon::create($year, 3, 21, 0, 0, 0, config('app.timezone'))
            ->addDays(easter_days($year));

        $holidays = [
            Carbon::create($year, 1, 1, 0, 0, 0, config('app.timezone'))->toDateString() => '1. nyttårsdag',
            Carbon::create($year, 5, 1, 0, 0, 0, config('app.timezone'))->toDateString() => 'Arbeidernes dag',
            Carbon::create($year, 5, 17, 0, 0, 0, config('app.timezone'))->toDateString() => 'Grunnlovsdag',
            Carbon::create($year, 12, 25, 0, 0, 0, config('app.timezone'))->toDateString() => '1. juledag',
            Carbon::create($year, 12, 26, 0, 0, 0, config('app.timezone'))->toDateString() => '2. juledag',
        ];

        $movingHolidays = [
            -7 => 'Palmesøndag',
            -3 => 'Skjærtorsdag',
            -2 => 'Langfredag',
            0 => '1. påskedag',
            1 => '2. påskedag',
            39 => 'Kristi himmelfartsdag',
            49 => '1. pinsedag',
            50 => '2. pinsedag',
        ];

        foreach ($movingHolidays as $daysFromEaster => $name) {
            $date = $easterSunday->copy()->addDays($daysFromEaster)->toDateString();
            $holidays[$date] = isset($holidays[$date]) ? $holidays[$date].' / '.$name : $name;
        }

        return $holidays;
    }
}
