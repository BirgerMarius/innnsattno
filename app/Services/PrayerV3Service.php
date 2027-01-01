<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/** Store only fully validated months. Reads never contact the provider. */
class PrayerV3Service
{
    private const FIELDS = ['fajr', 'duhr', 'asr', 'maghrib', 'isha'];

    public function identity(PrayerMonth $period, ?string $method = null): array
    {
        $place = config("prisons.all.{$period->prison}.prayer_v3", []);
        $code = $place['code'] ?? null;
        $method = $method ?? ($place['method'] ?? null);
        if (! $period->approvedFor($period->prison) || ! in_array($method, ['nord', 'sor'], true)
            || ! is_string($code) || $code !== config("prisons.prayer_locations.{$period->id}.district_code")) {
            throw new RuntimeException('Ugyldig sted eller beregningsmetode.');
        }
        return ['prison' => $period->prison, 'location_code' => $code, 'method' => $method,
            'year' => $period->start->year, 'month' => $period->start->month];
    }

    public function sync(PrayerMonth $period, ?string $method = null): bool
    {
        $identity = $this->identity($period, $method);
        $lock = Cache::lock('prayer-v3.'.implode('.', $identity), 90);
        if (! $lock->get()) return false;
        try {
            $error = null;
            try {
                $rows = $this->fetch($period, $identity);
                $this->save($period, $identity, $rows);
            } catch (Throwable $exception) {
                $error = $exception instanceof PrayerTimePayloadException ? $exception->getMessage() : 'Kildehenting eller lagring feilet.';
                DB::table('prayer_v3_months')->updateOrInsert($identity, ['last_attempt_at' => now(), 'last_error' => $error, 'updated_at' => now()]);
                app(ExternalDataFailureNotifier::class)->report('bonnetid-v3', $error, [
                    'operation' => 'prayer-v3-'.$identity['prison'].'-'.$identity['method'].'-'.$period->start->format('Y-m'),
                    'failure_kind' => $exception instanceof ConnectionException ? 'connection_exception' : ($exception instanceof RequestException ? 'http_status' : 'invalid_payload'),
                    'status' => $exception instanceof RequestException ? $exception->response?->status() : null,
                ]);
            }
            if (! $error) app(ExternalDataFailureNotifier::class)->reportSuccess('bonnetid-v3', 'prayer-v3-'.$identity['prison'].'-'.$identity['method'].'-'.$period->start->format('Y-m'));
            $local = $this->read($period, $identity['method']);
            $key = implode('.', [$identity['prison'], $identity['location_code'], $identity['method'], $period->start->format('Y-m')]);
            app(ExternalDataMonitor::class)->checked('bonnetid-v3', $key, 'prayer', 'Bønnetider v3 '.$key,
                $period->start->isSameMonth(now('Europe/Oslo')), ! $error, $local !== null || app(PrayerTimeService::class)->cachedMonth($period)['printable'], $error);
            if (config('prayer_v3.active') && $period->start->isSameMonth(now('Europe/Oslo'))) {
                $available = app(PrayerTimeService::class)->cachedMonth($period)['printable'];
                app(ExternalDataMonitor::class)->reserveCheck('bonnetid-v3-availability', $identity['prison'].'-'.$period->start->format('Y-m'),
                    $available ? null : 'Ingen komplett godkjent måned tilgjengelig.');
            }
            return ! $error;
        } finally {
            $lock->release();
        }
    }

    private function fetch(PrayerMonth $period, array $identity): array
    {
        $url = rtrim(config('prayer_v3.base_url'), '/').sprintf('/api/v3/bonnetid/%04d/%s/%s-%04d%02d.json',
            $identity['year'], $identity['method'], $identity['location_code'], $identity['year'], $identity['month']);
        $response = null;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $response = Http::acceptJson()->connectTimeout(3)->timeout(10)->get($url);
                if (! $response->serverError() || $attempt === 1) break;
            } catch (ConnectionException $e) {
                if ($attempt === 1) throw $e;
            }
            usleep(250000);
        }
        if (! $response || $response->status() !== 200) {
            if ($response) $response->throw();
            throw new PrayerTimePayloadException('Uventet HTTP-status fra Bønnetid v3.');
        }
        try { $raw = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new PrayerTimePayloadException('Ugyldig JSON fra Bønnetid v3.'); }
        if (! is_array($raw) || ! str_starts_with(ltrim($response->body()), '[')) throw new PrayerTimePayloadException('Forventet en liste med bønnetider.');
        $rows = [];
        foreach ($raw as $row) {
            if (! is_array($row) || ($row['district_code'] ?? null) !== $identity['location_code']
                || ! is_string($row['date'] ?? null) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $row['date'])
                || ! in_array(mb_strtolower(trim((string) ($row['kommune'] ?? ''))), config("prisons.prayer_locations.{$period->id}.names", []), true)) {
                throw new PrayerTimePayloadException('Feil sted eller dato i Bønnetid v3.');
            }
            $date = $row['date'];
            $normal = ['date' => substr($date, 8, 2).'-'.substr($date, 5, 2).'-'.substr($date, 0, 4),
                'district_code' => $identity['location_code'], 'kommune' => $row['kommune'], 'location_id' => $period->id];
            foreach (self::FIELDS as $field) {
                if (! is_string($row[$field] ?? null) || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $row[$field])) {
                    throw new PrayerTimePayloadException('Manglende eller ugyldig bønnetid.');
                }
                $normal[$field] = $row[$field];
            }
            $rows[] = $normal;
        }
        $rows = $period->normalise($rows);
        if (! $period->complete($rows)) throw new PrayerTimePayloadException('Ufullstendig måned fra Bønnetid v3.');
        return $rows;
    }

    private function save(PrayerMonth $period, array $identity, array $rows): void
    {
        DB::transaction(function () use ($period, $identity, $rows) {
            DB::table('prayer_v3_months')->insertOrIgnore($identity + ['created_at' => now(), 'updated_at' => now()]);
            $month = DB::table('prayer_v3_months')->where($identity)->lockForUpdate()->first();
            $old = DB::table('prayer_v3_days')->where('month_id', $month->id)->get()->keyBy('date');
            $changed = $old->count() !== count($rows);
            foreach ($rows as $row) {
                $date = substr($row['date'], 6, 4).'-'.substr($row['date'], 3, 2).'-'.substr($row['date'], 0, 2);
                $prior = $old[$date] ?? null;
                foreach (self::FIELDS as $field) {
                    if ($prior && $prior->$field !== $row[$field]) {
                        $changed = true;
                        DB::table('prayer_v3_corrections')->insert(['month_id' => $month->id, 'date' => $date, 'field' => $field,
                            'old_value' => $prior->$field, 'new_value' => $row[$field], 'detected_at' => now()]);
                    }
                }
                DB::table('prayer_v3_days')->updateOrInsert(['location_code' => $identity['location_code'], 'method' => $identity['method'], 'date' => $date],
                    ['month_id' => $month->id] + array_intersect_key($row, array_flip(self::FIELDS)));
            }
            DB::table('prayer_v3_months')->where('id', $month->id)->update(['last_attempt_at' => now(), 'last_checked_at' => now(),
                'last_changed_at' => $changed ? now() : $month->last_changed_at, 'last_error' => null, 'updated_at' => now()]);
        });
    }

    public function read(PrayerMonth $period, ?string $method = null): ?array
    {
        if (! Schema::hasTable('prayer_v3_months')) return null;
        $identity = $this->identity($period, $method);
        $month = DB::table('prayer_v3_months')->where($identity)->first();
        if (! $month || ! $month->last_checked_at) return null;
        $rows = [];
        foreach (DB::table('prayer_v3_days')->where('month_id', $month->id)->orderBy('date')->get() as $row) {
            if ($row->location_code !== $identity['location_code'] || $row->method !== $identity['method']) return null;
            $date = CarbonImmutable::parse($row->date, 'Europe/Oslo');
            $entry = ['date' => $date->format('d-m-Y'), 'location_id' => $period->id,
                'district_code' => $identity['location_code'], 'kommune' => config("prayer_reserve.places.{$period->prison}.name")];
            foreach (self::FIELDS as $field) $entry[$field] = $row->$field;
            $rows[] = $entry;
        }
        try { $rows = $period->normalise($rows); }
        catch (PrayerTimePayloadException $e) { return null; }
        return $period->complete($rows) ? ['days' => $rows, 'month' => $month] : null;
    }
}
