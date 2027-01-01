<?php

namespace App\Http\Controllers;

use App\Services\PrayerMonth;
use App\Services\PrayerTimeService;
use App\Services\PrintReturnUrl;
use Illuminate\Http\Request;

class PrayerController extends Controller
{
    private const MONTHS = [
        1 => 'Januar', 'Februar', 'Mars', 'April', 'Mai', 'Juni',
        'Juli', 'August', 'September', 'Oktober', 'November', 'Desember',
    ];

    public function __construct(private PrayerTimeService $prayerTimes)
    {
    }

    private function prisons(): array
    {
        return collect(config('prisons.all'))->map(fn (array $prison, string $slug) => [
            'id' => $prison['prayer_location_id'] ?? null, 'name' => $prison['name'], 'slug' => $slug,
            'available' => $prison['features']['prayer'] ?? false,
        ])->all();
    }

    public function ringerike(Request $request)
    {
        return $this->showMonth('ringerike', $request);
    }

    public function ilseng(Request $request)
    {
        return $this->showMonth('ilseng', $request);
    }

    public function printRingerike(Request $request)
    {
        return $this->showMonth('ringerike', $request, true);
    }

    public function printIlseng(Request $request)
    {
        return $this->showMonth('ilseng', $request, true);
    }

    public function prison(string $prison, Request $request)
    {
        return $this->showMonth($prison, $request);
    }

    public function prisonPrint(string $prison, Request $request)
    {
        return $this->showMonth($prison, $request, true);
    }

    private function showMonth(string $prison, Request $request, bool $print = false)
    {
        $location = $this->prisons()[$prison];
        abort_unless($location['available'], 404);
        $today = now('Europe/Oslo');
        $currentUrl = $this->prayerUrl($prison, $today->year, $today->month);
        $year = $this->integerQueryValue($request->query('year', $today->year), 1000, 9999);
        $month = $this->integerQueryValue($request->query('month', $today->month), 1, 12);
        if ($year === null || $month === null) {
            return redirect()->to($currentUrl);
        }

        if ($print && ($request->has('scope') || $request->has('months'))) {
            $months = $this->printMonths($request);
            if ($months === null || ! $request->has('year')) {
                return redirect()->to($currentUrl);
            }
            $statuses = [];
            foreach ($months as $number) {
                $statuses[$number] = $this->prayerTimes->cachedMonth(PrayerMonth::forPrison($prison, $year, $number));
            }

            return $this->printView($request, $location, $year, $statuses, $currentUrl);
        }

        $period = PrayerMonth::forPrison($prison, $year, $month);
        $status = ! config('prayer_v3.active') && $this->prayerTimes->canRefresh($period->start)
            ? $this->prayerTimes->month($period) : $this->prayerTimes->cachedMonth($period);
        if (! $this->prayerTimes->canRefresh($period->start) && ! $status['printable'] && ! $status['conflict']) {
            return redirect()->to($currentUrl);
        }

        if ($print) {
            return $this->printView($request, $location, $year, [$month => $status], $currentUrl);
        }

        $available = $this->prayerTimes->availableMonths($period, $status);
        $canVisit = fn ($date) => in_array($date->month, $available[$date->year] ?? [], true)
            || $this->prayerTimes->canRefresh($date);
        $previous = $period->start->subMonth();
        $next = $period->start->addMonth();

        return view('prayer.index', [
            'days' => $status['days'], 'status' => $status, 'prison' => $location,
            'year' => $year, 'month' => $month, 'monthNames' => self::MONTHS,
            'available' => $available,
            'previous' => $canVisit($previous) ? $previous : null,
            'next' => $canVisit($next) ? $next : null,
            'prayerUrl' => fn (int $year, int $month) => $this->prayerUrl($prison, $year, $month),
            'printUrl' => route('prison.prayer.print', ['prison' => $prison], false),
        ]);
    }

    private function printMonths(Request $request): ?array
    {
        $scope = $request->query('scope', 'selected');
        if ($scope === 'year') {
            return range(1, 12);
        }

        $values = $request->query('months', []);
        if ($scope !== 'selected' || ! is_array($values) || count($values) > 12) {
            return null;
        }
        $months = [];
        foreach ($values as $value) {
            $month = $this->integerQueryValue($value, 1, 12);
            if ($month === null) {
                return null;
            }
            $months[$month] = $month;
        }
        sort($months);

        return $months;
    }

    private function printView(Request $request, array $location, int $year, array $statuses, string $currentUrl)
    {
        $slug = $location['slug'];
        $returnUrl = $this->returnUrl($request, $slug)
            ?? ($statuses ? $this->prayerUrl($slug, $year, array_key_first($statuses)) : $currentUrl);

        $missing = array_filter($statuses, fn ($status) => ! $status['printable']);
        $ready = array_diff_key($statuses, $missing);

        return view('prayer.print', [
            'prison' => $location, 'year' => $year, 'monthNames' => self::MONTHS,
            'statuses' => $statuses, 'missing' => $missing, 'returnUrl' => $returnUrl,
            'retryUrl' => $missing && $ready ? route('prison.prayer.print', [
                'prison' => $slug, 'year' => $year, 'scope' => 'selected',
                'months' => array_keys($ready), 'return_to' => $returnUrl,
            ], false) : null,
            'prayerUrl' => fn (int $year, int $month) => $this->prayerUrl($slug, $year, $month),
        ]);
    }

    private function returnUrl(Request $request, string $slug): ?string
    {
        $source = app(PrintReturnUrl::class)->fromRequest($request);
        $path = route('prison.prayer', ['prison' => $slug], false);
        if (! $source || parse_url($source, PHP_URL_PATH) !== $path) {
            return null;
        }

        parse_str((string) parse_url($source, PHP_URL_QUERY), $params);
        $today = now('Europe/Oslo');
        $year = $this->integerQueryValue($params['year'] ?? $today->year, 1000, 9999);
        $month = $this->integerQueryValue($params['month'] ?? $today->month, 1, 12);

        return $year && $month ? $this->prayerUrl($slug, $year, $month) : null;
    }

    private function integerQueryValue(mixed $value, int $minimum, int $maximum): ?int
    {
        if ((! is_string($value) && ! is_int($value)) || ! preg_match('/^\d+$/D', (string) $value)) {
            return null;
        }

        $integer = (int) $value;

        return $integer >= $minimum && $integer <= $maximum ? $integer : null;
    }

    private function prayerUrl(string $prison, int $year, int $month): string
    {
        return route('prison.prayer', [
            'prison' => $prison,
            'year' => $year,
            'month' => $month,
        ], false);
    }
}
