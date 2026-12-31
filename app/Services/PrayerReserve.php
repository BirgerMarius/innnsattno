<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use JsonException;

/** Read-only. Neither the IRN cache nor the source monitor sees the local rows. */
final class PrayerReserve
{
    public const YEAR = 2027;

    public function __construct(private TimedVisibilityService $visibility)
    {
    }

    public function select(PrayerMonth $period, array $irn, bool $preview = false): array
    {
        $status = $irn + [
            'source' => $irn['days'] ? 'IRN' : null,
            'reserve' => null, 'comparison' => null, 'checked' => null, 'differences' => [],
            'invalidMarker' => false, 'valid' => false, 'approved' => false, 'active' => false, 'conflict' => false,
        ];
        $candidate = $this->candidate($period);
        if ($candidate === null) {
            return $status;
        }

        ['approved' => $approved, 'local' => $local, 'active' => $active] = $candidate;
        $january = $period->start->month === 1;
        [$start, $days] = $this->window($january);
        $visible = $this->visibility->isVisible($start, $days, now());
        $status['valid'] = (bool) $local;
        $status['invalidMarker'] = $candidate['invalidMarker'];
        $status['approved'] = $approved;
        $status['active'] = $active;
        $status['reserve'] = match (true) {
            ! $local => 'Lokal reserve mangler eller er avvist.',
            $status['invalidMarker'] => 'Ugyldig markør for lokal reserve.',
            ! $approved => 'Lokal reserve mangler godkjenning.',
            ! $active => 'Lokal reserve er godkjent, men deaktivert.',
            ! $visible => 'Lokal reserve er utenfor bruksperioden.',
            default => 'Lokal reserve er godkjent og aktivert.',
        };

        // Keep checking approved minutes on every read, including cached IRN
        // and after disabling fallback. A missing data file cannot clear a conflict.
        if (($approved || $preview) && $irn['printable']) {
            if ($period->minutesChecksum($irn['days']) === $candidate['minutes']) {
                $count = $period->start->daysInMonth * 5;
                $status['comparison'] = "$count av $count klokkeslett stemmer. IRN er valgt.";
            } else {
                $name = $january ? 'januarreserven' : 'årsreserven';
                $status['comparison'] = "Avvik mellom IRN og $name. Manuell vurdering kreves før utdeling.";
                $status['conflict'] = true;
                $status['differences'] = $local ? $period->differences($irn['days'], $local['days']) : [];

                $status['state'] = 'Sperret';
                $status['source'] = null;
                $status['printable'] = false;
                $status['days'] = [];
                $status['covered'] = 0;
            }
            return $status;
        }

        if ($approved && $active && $local && $visible) {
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
        if ($period->start->year !== self::YEAR || ! $period->approvedFor($period->prison)) {
            return null;
        }

        $spec = config("prayer_reserve.places.{$period->prison}");
        $name = $period->prison.'-'.$period->start->format('Y-m');
        $hashes = config('prayer_reserve.months')[$name.'.json'] ?? null;
        if (! $hashes || ($spec['id'] ?? null) !== $period->id) {
            return null;
        }

        $base = config('prayer_reserve.directory').'/'.$name;
        // Never let the year markers override a withdrawal of the original January files.
        $january = $period->start->month === 1;
        $marker = $january ? $base : $this->annualBase();
        $checksum = $january ? $hashes['file'] : config('prayer_reserve.manifest');

        $approved = $this->marked($marker.'.approved', $checksum);
        $active = $this->marked($marker.'.active', $checksum);

        return [
            'approved' => $approved, 'active' => $active,
            'invalidMarker' => (! $approved && ($active || file_exists($marker.'.approved') || is_link($marker.'.approved')))
                || (! $active && (file_exists($marker.'.active') || is_link($marker.'.active'))),
            'local' => $this->read($period, $spec + $hashes, $base.'.json'),
            'minutes' => $hashes['minutes'],
        ];
    }

    public function annualBase(): string
    {
        return config('prayer_reserve.directory').'/mihrab-'.self::YEAR;
    }

    public function yearApproved(): bool
    {
        return $this->marked($this->annualBase().'.approved', config('prayer_reserve.manifest'));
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

    private function read(PrayerMonth $period, array $spec, string $path): ?array
    {
        $raw = $this->contents($path, 32768);
        if ($raw === null || hash('sha256', $raw) !== $spec['file']) {
            return null;
        }

        try {
            $file = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
            $expected = [
                'prison' => $period->prison, 'municipality' => $spec['name'],
                'location_id' => $period->id, 'district_code' => $spec['code'],
                'year' => $period->start->year, 'month' => $period->start->month,
                'timezone' => 'Europe/Oslo', 'method' => 'Mihrab Methods', 'version' => config('prayer_reserve.version'),
                'authority' => 'norway', 'revision' => config('prayer_reserve.norway.revision'), 'corrections' => true,
                'minutes_sha256' => $spec['minutes'], 'approval' => 'pending',
            ] + ($period->start->month === 1 ? [
                'reference' => 'https://bonnetid.no/loc/'.$spec['code'], 'compared' => 155, 'exact' => 155,
            ] : [
                'reference' => 'Mihrab Methods 2026-12-31', 'compared' => 0, 'exact' => 0,
                'coordinates' => $spec['coordinates'],
                'corrections_sha256' => config('prayer_reserve.norway.corrections.sha256'),
            ]);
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

    public function issue(array $status): ?string
    {
        if ($status['conflict']) {
            return $status['comparison'].' '.($status['differences'][0] ?? '');
        }
        if ($status['invalidMarker'] || ! $status['valid']) {
            return 'Kontroller fil, godkjenning og stedsidentitet.';
        }

        return null;
    }

    /** January retains its original advance printing and expiry. The annual markers allow advance printing from New Year’s Eve. */
    private function window(bool $january): array
    {
        $year = CarbonImmutable::createMidnightDate(self::YEAR, 1, 1, 'Europe/Oslo');
        $start = $january ? $year->subMonth() : $year->subDay();
        $end = $january ? $year->addMonth() : $year->addYear();

        return [$start->toDateString(), $start->diffInDays($end)];
    }

    public function expires(bool $january = false): CarbonImmutable
    {
        return $this->visibility->window(...$this->window($january))['ends_at'];
    }

    public function upcomingChanges(): array
    {
        $changes = [];
        foreach (PrayerMonth::activeLocations() as $id => $slug) {
            foreach ([1 => 'Januarreserve', 2 => 'Årsreserve for bønnetider'] as $month => $title) {
                $candidate = $this->candidate(new PrayerMonth($id, self::YEAR, $month));
                if (! $candidate || ! $candidate['approved'] || ! $candidate['active'] || ($month === 1 && ! $candidate['local'])) {
                    continue;
                }
                $window = $this->visibility->window(...$this->window($month === 1));
                $name = config("prisons.all.$slug.name");
                $changes[] = ['date' => $window['starts_at'], 'type' => 'timed-visibility',
                    'title' => "$title åpner for $name", 'description' => 'Gyldige Mihrab-ark kan brukes ved manglende komplett IRN-måned.'];
                $changes[] = ['date' => $window['ends_at'], 'type' => 'timed-visibility',
                    'title' => "$title utløper for $name", 'description' => 'Disse reservearkene kan ikke lenger vises eller skrives ut.'];
            }
        }

        return $changes;
    }
}
