<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use JsonException;

/** Read-only. Neither the IRN cache nor the source monitor sees the local rows. */
final class PrayerReserve
{
    private const PERIOD = '2027-01';

    public function __construct(private TimedVisibilityService $visibility)
    {
    }

    public function select(PrayerMonth $period, array $irn): array
    {
        $status = $irn + [
            'source' => $irn['days'] ? 'IRN' : null,
            'reserve' => null, 'comparison' => null, 'checked' => null,
        ];
        $candidate = $this->candidate($period);
        if ($candidate === null) {
            return $status;
        }

        ['approved' => $approved, 'local' => $local, 'active' => $active] = $candidate;
        $status['reserve'] = match (true) {
            ! $local => 'Lokal reserve mangler eller er avvist.',
            ! $approved => 'Lokal reserve mangler godkjenning.',
            ! $active => 'Lokal reserve er godkjent, men deaktivert.',
            default => 'Lokal reserve er godkjent og aktivert.',
        };

        // Keep checking approved minutes on every read, including cached IRN
        // and after disabling fallback. A missing data file cannot clear a conflict.
        if ($approved && $irn['printable']) {
            if ($period->minutesChecksum($irn['days']) === $candidate['minutes']) {
                $status['comparison'] = '155 av 155 klokkeslett stemmer. IRN er valgt.';
            } else {
                $status['comparison'] = 'Avvik mellom IRN og januarreserven. Manuell vurdering kreves før utdeling.';
                $status['state'] = 'Sperret';
                $status['source'] = null;
                $status['printable'] = false;
                $status['days'] = [];
                $status['covered'] = 0;
            }
            return $status;
        }

        [$start, $days] = $this->window();
        if ($approved && $active && $local && $this->visibility->isVisible($start, $days, now())) {
            $status['source'] = 'Mihrab Methods';
            $status['state'] = 'Lokal, kontrollert reserve';
            $status['days'] = $local['days'];
            $status['covered'] = count($local['days']);
            $status['printable'] = true;
            $status['checked'] = $local['checked'];
        }

        return $status;
    }

    private function candidate(PrayerMonth $period): ?array
    {
        if ($period->start->format('Y-m') !== self::PERIOD || ! $period->approvedFor($period->prison)) {
            return null;
        }

        $spec = config("prayer_reserve.{$period->prison}");
        if (($spec['id'] ?? null) !== $period->id) {
            return null;
        }

        $base = $this->base($period);

        return [
            'approved' => $this->marked($base.'.approved', $spec['file']),
            'active' => $this->marked($base.'.active', $spec['file']),
            'local' => $this->read($period, $spec),
            'minutes' => $spec['minutes'],
        ];
    }

    private function base(PrayerMonth $period): string
    {
        return config('prayer_reserve.directory').'/'.$period->prison.'-'.self::PERIOD;
    }

    private function marked(string $path, string $checksum): bool
    {
        return $this->contents($path, 65) === $checksum."\n";
    }

    private function contents(string $path, int $limit): ?string
    {
        if (is_link($path) || ! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $data = @file_get_contents($path, false, null, 0, $limit + 1);

        return is_string($data) && strlen($data) <= $limit ? $data : null;
    }

    private function read(PrayerMonth $period, array $spec): ?array
    {
        $raw = $this->contents($this->base($period).'.json', 32768);
        if ($raw === null || hash('sha256', $raw) !== $spec['file']) {
            return null;
        }

        try {
            $file = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
            $expected = [
                'prison' => $period->prison, 'municipality' => $spec['name'],
                'location_id' => $period->id, 'district_code' => $spec['code'],
                'year' => $period->start->year, 'month' => $period->start->month,
                'timezone' => 'Europe/Oslo', 'method' => 'Mihrab Methods', 'version' => '1.40.1',
                'authority' => 'norway', 'revision' => 1, 'corrections' => true,
                'reference' => 'https://bonnetid.no/loc/'.$spec['code'],
                'compared' => 155, 'exact' => 155, 'minutes_sha256' => $spec['minutes'],
                'approval' => 'pending', // Original candidate. Approval is always external.
            ];
            foreach ($expected as $key => $value) {
                if (($file[$key] ?? null) !== $value) {
                    return null;
                }
            }
            $days = $period->normalise($file['days'] ?? null);
            if (! $period->complete($days) || $period->minutesChecksum($days) !== $spec['minutes']) {
                return null;
            }
            foreach ($days as $day) {
                if (($day['district_code'] ?? null) !== $spec['code'] || ($day['location_id'] ?? null) !== $period->id
                    || ($day['kommune'] ?? null) !== $spec['name']) {
                    return null;
                }
            }

            $times = [];
            $format = 'Y-m-d\TH:i:s.uP';
            foreach (['generated_at', 'checked_at'] as $field) {
                $value = $file[$field] ?? null;
                $timestamp = is_string($value) ? date_create_immutable_from_format($format, $value) : false;
                if (! $timestamp || $timestamp->format($format) !== $value) {
                    return null;
                }
                $times[$field] = $timestamp;
            }
            $checked = $times['checked_at'];
            if ($checked < $times['generated_at']) {
                return null;
            }

            return ['days' => $days, 'checked' => $checked->setTimezone(new \DateTimeZone('Europe/Oslo'))->format('d.m.Y H:i')];
        } catch (JsonException | PrayerTimePayloadException $e) {
            return null;
        }
    }

    /** Allow advance printing in December, expire at the start of February. */
    private function window(): array
    {
        $month = CarbonImmutable::parse(self::PERIOD.'-01', 'Europe/Oslo');
        $start = $month->subMonth();

        return [$start->toDateString(), $start->diffInDays($month->addMonth())];
    }

    public function upcomingChanges(): array
    {
        [$start, $days] = $this->window();
        $window = $this->visibility->window($start, $days);
        $changes = [];
        $month = CarbonImmutable::parse(self::PERIOD.'-01', 'Europe/Oslo');
        foreach (PrayerMonth::activeLocations() as $id => $slug) {
            $candidate = $this->candidate(new PrayerMonth($id, $month->year, $month->month));
            if (! $candidate || ! $candidate['approved'] || ! $candidate['active'] || ! $candidate['local']) {
                continue;
            }
            $name = config("prisons.all.$slug.name");
            $changes[] = ['date' => $window['starts_at'], 'type' => 'timed-visibility',
                'title' => "Januarreserve åpner for $name", 'description' => 'Mihrab Methods kan brukes ved manglende komplett IRN-måned.'];
            $changes[] = ['date' => $window['ends_at'], 'type' => 'timed-visibility',
                'title' => "Januarreserve utløper for $name", 'description' => 'Lokal reserve for bønnetider kan ikke lenger vises eller skrives ut.'];
        }

        return $changes;
    }
}
