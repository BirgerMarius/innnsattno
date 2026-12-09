<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\RequestException;
use JsonException;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

class WeatherForecastService
{
    private const STALE_TTL_SECONDS = 21600;

    public function __construct(private ExternalDataFailureNotifier $failureNotifier)
    {
    }

    public function forecast(string $locationKey = 'ringerike', bool $check = false): array
    {
        $location = config("prisons.all.{$locationKey}.weather");

        if (!is_array($location)) {
            throw new RuntimeException("Ukjent værsted: {$locationKey}");
        }

        $cacheKey = 'weather.'.$locationKey.'.forecast';
        $fresh = Cache::get($cacheKey);
        if (! $check && is_array($fresh)) {
            return $fresh;
        }

        try {
            $forecast = $this->fetchForecast($location);
            if ($check && ! $this->coversToday($forecast)) {
                throw new RuntimeException('Værvarselet dekker ikke i dag.');
            }

            Cache::put($cacheKey, $forecast, now()->addSeconds((int) config('services.weather.cache_ttl', 1800)));
            Cache::put($this->staleCacheKey($locationKey), $forecast, now()->addSeconds(self::STALE_TTL_SECONDS));
            $this->failureNotifier->reportSuccess('met-weather', $locationKey);
            if ($check) app(ExternalDataMonitor::class)->checked('met-weather', $locationKey, 'weather', 'Værmelding '.$locationKey, false, true, true);

            return $forecast;
        } catch (Throwable $exception) {
            $this->failureNotifier->report('met-weather', $this->failureSummary($exception), [
                'operation' => $locationKey,
                'failure_kind' => $this->failureKind($exception),
                'status' => $exception instanceof RequestException ? $exception->response?->status() : null,
            ]);

            $stale = Cache::get($this->staleCacheKey($locationKey));
            if ($check) app(ExternalDataMonitor::class)->checked('met-weather', $locationKey, 'weather', 'Værmelding '.$locationKey, false, false, is_array($stale) && $this->coversToday($stale), $this->failureSummary($exception));
            if (is_array($stale)) {
                return $stale;
            }

            throw $exception;
        }
    }

    public function refresh(string $locationKey): void
    {
        $lock = Cache::lock('fetch.weather.'.$locationKey, 30);
        if (! $lock->get()) return;
        try { $this->forecast($locationKey, true); } catch (Throwable $exception) {
            // forecast has already logged and recorded the failed source check.
        } finally { $lock->release(); }
    }

    public function coversToday(array $forecast): bool
    {
        return $this->forecastCoversToday($forecast);
    }

    /** Read only locally cached forecasts; never fetch on a front-page request. */
    public function frontPageForecast(string $locationKey): ?array
    {
        foreach (['weather.'.$locationKey.'.forecast' => false, $this->staleCacheKey($locationKey) => true] as $key => $stale) {
            $forecast = Cache::get($key);
            if (! is_array($forecast)) continue;
            $points = collect($forecast['hours'] ?? [])->filter(function ($point) {
                if (! is_array($point) || ! isset($point['time'], $point['temperature'])) return false;
                try { return Carbon::parse($point['time'])->betweenIncluded(now(), now()->addHours(2)); } catch (Throwable $ignored) { return false; }
            })->sortBy(fn ($point) => Carbon::parse($point['time'])->timestamp);
            $point = $points->first();
            $days = collect($forecast['days'] ?? [])->filter(function ($day) {
                if (! is_array($day) || empty($day['date']) || ! is_numeric($day['temperature_min'] ?? null)
                    || ! is_numeric($day['temperature_max'] ?? null) || empty($day['icon'])) return false;
                try {
                    $date = Carbon::parse($day['date'])->setTimezone('Europe/Oslo')->toDateString();
                    $today = now('Europe/Oslo')->startOfDay();
                    return in_array($date, [$today->copy()->addDay()->toDateString(), $today->copy()->addDays(2)->toDateString()], true);
                } catch (Throwable $ignored) { return false; }
            })->map(function ($day) {
                $day['date'] = Carbon::parse($day['date'])->setTimezone('Europe/Oslo');
                return $day;
            })->sortBy(fn ($day) => $day['date']->timestamp)->unique(fn ($day) => $day['date']->toDateString())->values()->all();
            if ($point || $days) {
                if ($point) {
                    $point['time'] = Carbon::parse($point['time'])->setTimezone('Europe/Oslo');
                }
                $location = config("prisons.all.{$locationKey}.weather", []);
                return ['point' => $point, 'days' => $days, 'location' => $location['short_name'] ?? $location['name'] ?? '',
                    'stale' => $stale, 'updated_at' => $forecast['updated_at'] ?? null];
            }
        }
        return null;
    }

    private function forecastCoversToday(array $forecast): bool
    {
        foreach ($forecast['days'] ?? [] as $day) {
            try { if (Carbon::parse($day['date'])->isSameDay(now('Europe/Oslo'))) return true; } catch (Throwable $ignored) {}
        }
        return false;
    }

    private function fetchForecast(array $location): array
    {
        $response = Http::acceptJson()
            ->withHeaders(['User-Agent' => config('services.weather.user_agent')])
            ->connectTimeout(3)
            ->timeout((int) config('services.weather.timeout', 10))
            ->get(config('services.weather.base_url'), [
                'lat' => $location['latitude'],
                'lon' => $location['longitude'],
            ])
            ->throw();

        try {
            $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new UnexpectedValueException('Værtjenesten returnerte ugyldig JSON.', 0, $exception);
        }

        $timeSeries = data_get($payload, 'properties.timeseries');

        if (!is_array($timeSeries) || $timeSeries === []) {
            throw new RuntimeException('Værtjenesten returnerte ingen prognosepunkter.');
        }

        $points = collect($timeSeries)
            ->map(function (array $point) {
                $time = Carbon::parse($point['time'])->setTimezone('Europe/Oslo');
                $details = data_get($point, 'data.instant.details', []);
                $nextOneHour = data_get($point, 'data.next_1_hours', []);
                $nextSixHours = data_get($point, 'data.next_6_hours', []);
                $symbolPeriod = $nextOneHour ?: $nextSixHours;

                return [
                    'time' => $time,
                    'temperature' => $details['air_temperature'] ?? null,
                    'wind_speed' => $details['wind_speed'] ?? null,
                    'symbol' => data_get($symbolPeriod, 'summary.symbol_code'),
                    'precipitation_1h' => data_get($nextOneHour, 'details.precipitation_amount'),
                    'precipitation_6h' => data_get($nextSixHours, 'details.precipitation_amount'),
                ];
            });

        $hours = $points->filter(fn (array $point) => $point['time']->gte(now()) && $point['temperature'] !== null)
            ->sortBy('time')->take(24)->map(fn (array $point) => [
                'time' => $point['time'],
                'temperature' => round($point['temperature']),
                'icon' => $this->icon($point['symbol']),
                'description' => $this->description($point['symbol']),
                'precipitation_1h' => $point['precipitation_1h'],
            ])->values()->all();

        $days = $points
            ->groupBy(fn (array $point) => $point['time']->toDateString())
            ->take(7)
            ->map(function ($points) {
                $representative = $points->sortBy(
                    fn (array $point) => abs($point['time']->hour - 12)
                )->first();
                $temperatures = $points->pluck('temperature')->filter(fn ($value) => $value !== null);

                return [
                    'date' => $representative['time'],
                    'temperature_min' => $temperatures->isEmpty() ? null : round($temperatures->min()),
                    'temperature_max' => $temperatures->isEmpty() ? null : round($temperatures->max()),
                    'wind_speed' => $representative['wind_speed'] === null
                        ? null
                        : round($representative['wind_speed'], 1),
                    'precipitation' => $this->dailyPrecipitation($points),
                    'description' => $this->description($representative['symbol']),
                    'icon' => $this->icon($representative['symbol']),
                ];
            })
            ->values()
            ->all();

        return [
            'location' => $location['name'],
            'updated_at' => Carbon::parse(
                data_get($payload, 'properties.meta.updated_at', $timeSeries[0]['time'])
            )->setTimezone('Europe/Oslo'),
            'days' => $days,
            'hours' => $hours,
        ];
    }

    private function dailyPrecipitation($points): ?float
    {
        $total = 0;
        $hasPrecipitation = false;
        $coveredPeriods = [];
        $dayEndsAt = $points->first()['time']->copy()->startOfDay()->addDay();

        foreach ($points->sortBy('time') as $point) {
            if ($point['precipitation_1h'] === null) {
                continue;
            }

            $periodEndsAt = $point['time']->copy()->addHour();

            if ($periodEndsAt->gt($dayEndsAt)) {
                continue;
            }

            $total += $point['precipitation_1h'];
            $hasPrecipitation = true;
            $coveredPeriods[] = [$point['time'], $periodEndsAt];
        }

        foreach ($points->sortBy('time') as $point) {
            if ($point['precipitation_6h'] === null) {
                continue;
            }

            $periodEndsAt = $point['time']->copy()->addHours(6);
            $overlapsCoveredPeriod = collect($coveredPeriods)->contains(
                fn (array $period) => $point['time']->lt($period[1])
                    && $periodEndsAt->gt($period[0])
            );

            if ($periodEndsAt->gt($dayEndsAt) || $overlapsCoveredPeriod) {
                continue;
            }

            $total += $point['precipitation_6h'];
            $hasPrecipitation = true;
            $coveredPeriods[] = [$point['time'], $periodEndsAt];
        }

        return $hasPrecipitation ? round($total, 1) : null;
    }

    private function description(?string $symbol): string
    {
        $symbol = (string) $symbol;

        if (str_contains($symbol, 'thunder')) {
            return 'Tordenvær';
        }
        if (str_contains($symbol, 'snow') || str_contains($symbol, 'sleet')) {
            return 'Snø eller sludd';
        }
        if (str_contains($symbol, 'rain')) {
            return 'Regn';
        }
        if (str_contains($symbol, 'fog')) {
            return 'Tåke';
        }
        if (str_contains($symbol, 'partlycloudy')) {
            return 'Delvis skyet';
        }
        if (str_contains($symbol, 'cloudy')) {
            return 'Skyet';
        }
        if (str_contains($symbol, 'fair')) {
            return 'Lettskyet';
        }
        if (str_contains($symbol, 'clearsky')) {
            return 'Klart vær';
        }

        return 'Værmelding';
    }

    private function icon(?string $symbol): string
    {
        $symbol = (string) $symbol;

        if (str_contains($symbol, 'thunder')) {
            return '⛈️';
        }
        if (str_contains($symbol, 'snow') || str_contains($symbol, 'sleet')) {
            return '🌨️';
        }
        if (str_contains($symbol, 'rain')) {
            return '🌧️';
        }
        if (str_contains($symbol, 'fog')) {
            return '🌫️';
        }
        if (str_contains($symbol, 'partlycloudy') || str_contains($symbol, 'fair')) {
            return '⛅';
        }
        if (str_contains($symbol, 'cloudy')) {
            return '☁️';
        }
        if (str_contains($symbol, 'clearsky')) {
            return '☀️';
        }

        return '🌦️';
    }

    private function staleCacheKey(string $locationKey): string
    {
        return 'weather.'.$locationKey.'.forecast.stale';
    }

    private function failureKind(Throwable $exception): string
    {
        if ($exception instanceof \Illuminate\Http\Client\ConnectionException) {
            return 'connection_exception';
        }

        if ($exception instanceof RequestException) {
            return 'http_status';
        }

        if ($exception instanceof UnexpectedValueException && $exception->getPrevious() instanceof JsonException) {
            return 'invalid_json';
        }

        return 'invalid_payload';
    }

    private function failureSummary(Throwable $exception): string
    {
        if ($exception instanceof RequestException) {
            return 'MET Norge svarte med HTTP-status '.$exception->response?->status().'.';
        }

        if ($exception instanceof \Illuminate\Http\Client\ConnectionException) {
            return 'MET Norge kunne ikke nås.';
        }

        if ($exception instanceof UnexpectedValueException) {
            return $exception->getMessage();
        }

        return 'MET Norge returnerte ingen brukbare værdata.';
    }
}
