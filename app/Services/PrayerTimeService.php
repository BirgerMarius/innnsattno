<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use JsonException;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

class PrayerTimeService
{
    private const FRESH_TTL_SECONDS = 21600;
    private const FAILURE_REUSE_SECONDS = 60;

    public function __construct(private ExternalDataFailureNotifier $failureNotifier, private PrayerReserve $reserve)
    {
    }

    public function getMonth(int $locationId, int $year, int $month, string $operation = 'prayer-times', bool $check = false): array
    {
        return $this->month(new PrayerMonth($locationId, $year, $month), $check, $operation)['days'];
    }

    public function refreshMonth(int $locationId, int $year, int $month): void
    {
        $this->getMonth($locationId, $year, $month, 'prayer-times', true);
    }

    public function month(PrayerMonth $period, bool $check = false, string $operation = 'prayer-times'): array
    {
        $saved = $this->read($period);
        if (! $period->approvedFor($period->prison) || (! $check && $this->reuse($saved))) {
            return $this->status($period, $saved);
        }

        $key = $this->key($period);
        $lock = Cache::lock('fetch.'.$key, 45);
        if (! $lock->get()) {
            return $this->status($period, $saved);
        }

        try {
            $saved = $this->read($period);
            if (! $check && $this->reuse($saved)) {
                return $this->status($period, $saved);
            }

            $source = [];
            $failure = null;
            try {
                $source = $period->normalise($this->fetch($period->id, $period->start->year, $period->start->month));
                if ($source === []) {
                    throw new PrayerTimePayloadException('Leverandøren returnerte en tom liste.', kind: 'empty_month');
                }
                if (! $period->complete($source)) {
                    throw new PrayerTimePayloadException('Leverandøren returnerte ufullstendige bønnetider.', kind: 'incomplete_month');
                }
            } catch (Throwable $e) {
                $failure = $e;
            }

            $previous = $saved;
            if (! $failure) {
                $saved = ['days' => $source, 'approved' => true, 'success' => now()->timestamp, 'error' => null];
            } else {
                // A patchwork of partial responses never becomes an approved print.
                if (! $saved['approved']) {
                    $saved['days'] = $period->supplement($saved['days'], $source);
                }
                $saved['error'] = $this->summary($failure);
                $saved['failureKind'] = $this->failureKind($failure);
            }
            $saved['attempt'] = now()->timestamp;
            Cache::forever($key, $saved);
            if (! $failure) {
                // Discovery only. The selector revalidates every month, even for indexed years.
                $index = $this->yearsKey($period);
                $years = Cache::get($index, []);
                if (! in_array($period->start->year, $years, true)) {
                    $years[] = $period->start->year;
                    Cache::forever($index, $years);
                }
            }

            if ($check) {
                $this->recordCoverage($period, $source, $saved);
            }
            if ($failure) {
                $this->failureNotifier->report('bonnetid-no', $saved['error'], [
                    'operation' => $operation,
                    'failure_kind' => $saved['failureKind'],
                    'status' => $failure instanceof RequestException ? $failure->response?->status() : null,
                    'location_id' => $period->id, 'year' => $period->start->year, 'month' => $period->start->month,
                ] + ($failure instanceof PrayerTimePayloadException ? $failure->diagnostics() : []));
            } else {
                $this->failureNotifier->reportSuccess('bonnetid-no', $operation);
            }

            $status = $this->status($period, $saved);
            if ($status['conflict']) {
                app(ExternalDataMonitor::class)->reserveCheck('mihrab-'.$period->prison,
                    $period->prison.'-'.$period->start->format('Y-m'),
                    $this->reserve->issue($status));
            }
            if ($status['comparison'] && ! $failure && (! $previous['approved']
                || $period->minutesChecksum($previous['days']) !== $period->minutesChecksum($source))) {
                Log::info('Kontroll av bønnetider mot Mihrab.', [
                    'prison' => $period->prison, 'location_id' => $period->id,
                    'period' => $status['period'], 'result' => $status['comparison'],
                    'differences' => $status['differences'],
                ]);
            }

            return $status;
        } finally {
            $lock->release();
        }
    }

    /** A single page may refresh IRN only in the original three-month window. */
    public function canRefresh(CarbonImmutable $month): bool
    {
        $current = now('Europe/Oslo')->toImmutable()->startOfMonth();

        return $month->betweenIncluded($current->subMonth(), $current->addMonth());
    }

    /** Discover printable months from local sources only, including adjacent calendar years. */
    public function availableMonths(PrayerMonth $selected, array $status): array
    {
        $year = $selected->start->year;
        $current = now('Europe/Oslo')->year;
        // Adjacent years also cover legacy caches written before the year index existed.
        $years = array_unique([
            $current - 1, $current, $current + 1, PrayerReserve::YEAR, $year - 1, $year, $year + 1,
            ...Cache::get($this->yearsKey($selected), []),
            ...$this->v3Years($selected),
        ]);
        sort($years);
        $months = [];
        foreach ($years as $candidate) {
            if ($candidate < 1000 || $candidate > 9999) {
                continue;
            }
            foreach (range(1, 12) as $month) {
                $result = $candidate === $year && $month === $selected->start->month
                    ? $status
                    : $this->cachedMonth(new PrayerMonth($selected->id, $candidate, $month));
                if ($result['printable']) {
                    $months[$candidate][] = $month;
                }
            }
        }

        return $months;
    }

    private function v3Years(PrayerMonth $period): array
    {
        if (! config('prayer_v3.active') || ! \Illuminate\Support\Facades\Schema::hasTable('prayer_v3_months') || ! $period->approvedFor($period->prison)) return [];
        try {
            $identity = app(PrayerV3Service::class)->identity($period);
        } catch (RuntimeException $e) {
            return [];
        }
        return DB::table('prayer_v3_months')->where('prison', $identity['prison'])->where('location_code', $identity['location_code'])
            ->where('method', $identity['method'])->whereNotNull('last_checked_at')->distinct()->pluck('year')->map(fn ($year) => (int) $year)->all();
    }

    /** Local data only. Never run a source check while rendering the dashboard or collecting a print set. */
    public function cachedMonth(PrayerMonth $period, bool $preview = false): array
    {
        // Legacy IRN caches do not identify a v3 method and cannot be silently mixed.
        $saved = config('prayer_v3.active')
            ? ['days' => [], 'approved' => false, 'success' => null, 'error' => null]
            : $this->read($period);
        $v3 = null;
        if (config('prayer_v3.active') && $period->approvedFor($period->prison)) {
            try {
                $v3 = app(PrayerV3Service::class)->read($period);
            } catch (RuntimeException $e) {
                $saved['error'] = 'Bønnetider v3 har ugyldig steds- eller metodekonfigurasjon.';
            }
            if ($v3) {
                $saved = ['days' => $v3['days'], 'approved' => true,
                    'success' => \Carbon\Carbon::parse($v3['month']->last_checked_at)->timestamp,
                    'error' => $v3['month']->last_error];
            }
        }
        $status = $this->status($period, $saved, $preview);
        if ($v3 && $status['source'] === 'IRN') $status['source'] = 'IRN v3';
        return $status;
    }

    /** Compare a staged v3 month to existing approved cache and Mihrab checksums without activation. */
    public function compareV3(PrayerMonth $period, ?string $method = null): array
    {
        $candidate = app(PrayerV3Service::class)->read($period, $method);
        if (! $candidate) return ['candidate' => false, 'legacy' => null, 'reserve' => null, 'reserveDifferences' => []];
        $legacy = $this->read($period);
        $differences = $legacy['approved'] ? $period->differences($candidate['days'], $legacy['days']) : null;
        $status = $this->reserve->select($period, [
            'days' => $candidate['days'], 'printable' => true, 'period' => $period->start->format('m.Y'),
            'state' => 'Kontroll', 'covered' => count($candidate['days']), 'total' => $period->start->daysInMonth,
            'updated' => null, 'error' => null,
        ], true);
        return ['candidate' => true, 'legacy' => $differences, 'reserve' => $status['comparison'], 'reserveDifferences' => $status['differences']];
    }

    /** Recheck files immediately before evaluation, including incidents opened before activation.
     * Keep the stored usable flag specific to IRN so the scheduler continues retrying.
     */
    public function applyReserveCoverage(iterable $rows, bool $record = false): void
    {
        $months = [];
        foreach ($rows as $row) {
            if (! $row->failure_count || $row->usable
                || ! preg_match('/^(\d+)-(\d{4})-(\d{2})-(\d{2})$/D', $row->coverage_key, $parts)
                || (int) $parts[2] !== PrayerReserve::YEAR || ! checkdate($parts[3], $parts[4], $parts[2])
                || ($row->active_until && now()->gt($row->active_until))) {
                continue;
            }
            $key = substr($row->coverage_key, 0, -3);
            $months[$key] ??= $this->cachedMonth(new PrayerMonth($parts[1], $parts[2], $parts[3]));
            $row->suppressed = $months[$key]['source'] === 'Mihrab Methods';
            $row->usable = $row->suppressed;
            $description = 'Bønnetider '.$parts[1].' – '.substr($row->coverage_key, -10)
                .($row->suppressed ? ' · Påminnelse undertrykt, komplett Mihrab-reserve.' : '');
            if ($record && $description !== $row->description) {
                DB::table('external_data_checks')->where('id', $row->id)
                    ->where('last_check_at', $row->last_check_at)->update(['description' => $description]);
                $row->description = $description;
            }
        }
    }

    private function yearsKey(PrayerMonth $period): string
    {
        return "prayer-times.irn.{$period->prison}.{$period->id}.years";
    }

    private function key(PrayerMonth $period): string
    {
        return "prayer-times.irn.{$period->prison}.{$period->id}.".$period->start->format('Y-m');
    }

    private function read(PrayerMonth $period): array
    {
        $empty = ['days' => [], 'approved' => false, 'success' => null, 'error' => null];
        if (! $period->approvedFor($period->prison)) {
            return ['error' => 'Steds-ID er ikke godkjent.'] + $empty;
        }

        $saved = Cache::get($this->key($period));
        if (is_array($saved)) {
            try {
                $saved['days'] = $period->normalise($saved['days'] ?? null);
                $saved['approved'] = ($saved['approved'] ?? false) && $period->complete($saved['days']);
                return $saved + $empty;
            } catch (PrayerTimePayloadException $e) {
                $empty['error'] = $e->getMessage();
            }
        }

        // Read the former ID-specific keys in place, without inventing a fetch time.
        $suffix = $period->start->format('Y-m').'.location-'.$period->id;
        foreach (['fresh', 'stale'] as $kind) {
            $legacy = Cache::get("prayer-times.$kind.$suffix");
            if ($legacy === null) {
                continue;
            }
            try {
                $rows = $period->normalise($legacy);
                if ($period->complete($rows)) {
                    return ['days' => $rows, 'approved' => true, 'legacy_fresh' => $kind === 'fresh'] + $empty;
                }
                $empty['days'] = $period->supplement($rows, $empty['days']);
            } catch (PrayerTimePayloadException $e) {
                $empty['error'] = $e->getMessage();
            }
        }

        return $empty;
    }

    private function reuse(array $saved): bool
    {
        // Never repeat a failed source request on every page view. Scheduled checks bypass this.
        return $this->fresh($saved) || ($saved['attempt'] ?? 0) > now()->timestamp - self::FAILURE_REUSE_SECONDS;
    }

    private function fresh(array $saved): bool
    {
        return $saved['approved'] && ! $saved['error'] && (($saved['legacy_fresh'] ?? false)
            || $saved['success'] > now()->timestamp - self::FRESH_TTL_SECONDS);
    }

    private function status(PrayerMonth $period, array $saved, bool $preview = false): array
    {
        $covered = count($period->completeDates($saved['days']));
        $state = match (true) {
            $this->fresh($saved) => 'Oppdatert',
            $saved['approved'] => 'Eldre reserve',
            $saved['days'] !== [] => 'Ufullstendig',
            default => 'Mangler',
        };

        return $this->reserve->select($period, [
            'days' => $saved['days'], 'printable' => $saved['approved'],
            'period' => $period->start->format('m.Y'), 'state' => $state,
            'covered' => $covered, 'total' => $period->start->daysInMonth,
            'updated' => $saved['success'] ? now('Europe/Oslo')->setTimestamp($saved['success'])->format('d.m.Y H:i') : null,
            'error' => $saved['error'], 'failureKind' => $saved['failureKind'] ?? null,
        ], $preview);
    }

    private function recordCoverage(PrayerMonth $period, array $source, array $saved): void
    {
        $today = now('Europe/Oslo')->startOfDay();
        $incident = DB::table('external_data_incidents')->where('service', 'bonnetid-no')->first();
        $alerted = $incident ? (json_decode($incident->affected_keys, true) ?: []) : [];
        $dates = $period->completeDates($source);
        $available = $period->completeDates($saved['days']);
        $end = $period->start->endOfMonth();
        for ($date = $period->start; $date->lte($end); $date = $date->addDay()) {
            $key = $period->id.'-'.$date->toDateString();
            if (($date->lt($today) || $date->gt($today->copy()->addDays(7))) && ! in_array($key, $alerted, true)) {
                continue;
            }
            $day = $date->format('d-m-Y');
            app(ExternalDataMonitor::class)->checked(
                'bonnetid-no', $key, 'prayer', 'Bønnetider '.$period->id.' – '.$date->toDateString(),
                $date->isSameDay($today), isset($dates[$day]), isset($available[$day]), $saved['error'],
                $date->endOfDay()->setTimezone(config('app.timezone'))->toMutable()
            );
        }
    }

    private function fetch(int $locationId, int $year, int $month): array
    {
        $token = config('services.prayer_times.api_token');
        if (! is_string($token) || trim($token) === '') {
            throw new RuntimeException('Bønnetid.no API-token er ikke konfigurert.');
        }

        $response = null;

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = Http::acceptJson()
                    ->withHeaders(['api-token' => $token])
                    ->connectTimeout(3)
                    ->timeout(10)
                    ->get(rtrim((string) config('services.prayer_times.base_url'), '/')."/{$locationId}/{$year}/{$month}/");

                if (! $response->serverError() || $attempt === 2) {
                    break;
                }
            } catch (ConnectionException $exception) {
                if ($attempt === 2) {
                    throw $exception;
                }
            }

            usleep(250000);
        }

        if ($response === null) {
            throw new ConnectionException('Bønnetid.no svarte ikke.');
        }

        $response->throw();

        try {
            $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new UnexpectedValueException('Bønnetid.no returnerte ugyldig JSON.', 0, $exception);
        }

        if ($response->status() !== 200 || ! str_starts_with(ltrim($response->body()), '[')) {
            throw new PrayerTimePayloadException('Forventet en liste med bønnetider.');
        }

        return $payload;
    }

    private function failureKind(Throwable $exception): string
    {
        if ($exception instanceof ConnectionException) {
            return 'connection_exception';
        }

        if ($exception instanceof RequestException) {
            return in_array($exception->response?->status(), [401, 403], true) ? 'access_denied' : 'http_status';
        }

        if ($exception instanceof PrayerTimePayloadException) {
            return $exception->failureKind();
        }

        if ($exception instanceof UnexpectedValueException && $exception->getPrevious() instanceof JsonException) {
            return 'invalid_json';
        }

        if ($exception instanceof UnexpectedValueException) {
            return 'invalid_payload';
        }

        if ($exception instanceof RuntimeException) {
            return 'configuration_error';
        }

        return 'unexpected_error';
    }

    private function summary(Throwable $exception): string
    {
        if ($exception instanceof RequestException && in_array($exception->response?->status(), [401, 403], true)) {
            return 'Tilgangen til Bønnetid.no ble avvist.';
        }

        if ($exception instanceof RequestException) {
            return 'Bønnetid.no svarte med HTTP-status '.$exception->response?->status().'.';
        }

        if ($exception instanceof ConnectionException) {
            return 'Bønnetid.no kunne ikke nås.';
        }

        if ($exception instanceof PrayerTimePayloadException) {
            return $exception->getMessage();
        }

        if ($exception instanceof UnexpectedValueException) {
            return 'Bønnetid.no returnerte ugyldig JSON.';
        }

        return 'Bønnetider kunne ikke hentes fra Bønnetid.no.';
    }
}
