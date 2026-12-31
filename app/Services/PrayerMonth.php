<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/** Validation shared by the provider, legacy caches, monitoring and print. */
final class PrayerMonth
{
    private const FIELDS = ['fajr', 'duhr', 'asr', 'maghrib', 'isha'];

    public CarbonImmutable $start;
    public string $prison;
    private array $location;

    public function __construct(public int $id, int $year, int $month)
    {
        if (! checkdate($month, 1, $year)) {
            throw new \InvalidArgumentException('Ugyldig periode for bønnetider.');
        }
        $this->start = CarbonImmutable::createMidnightDate($year, $month, 1, 'Europe/Oslo');
        $this->location = config("prisons.prayer_locations.$id", []);
        $this->prison = $this->location['prison'] ?? '';
    }

    public static function forPrison(string $prison, int $year, int $month): self
    {
        $id = config("prisons.all.$prison.prayer_location_id");
        $period = new self(is_int($id) || ctype_digit((string) $id) ? (int) $id : 0, $year, $month);

        return $period->approvedFor($prison) ? $period : new self(0, $year, $month);
    }

    /** @return array<int, string> Approved provider ID to active prison slug. */
    public static function activeLocations(): array
    {
        $locations = [];
        foreach (config('prisons.prayer_locations', []) as $id => $location) {
            $slug = $location['prison'];
            $config = config("prisons.all.$slug");
            if (($config['features']['prayer'] ?? false)
                && (string) ($config['prayer_location_id'] ?? '') === (string) $id) {
                $locations[$id] = $slug;
            }
        }

        return $locations;
    }

    public function approvedFor(string $prison): bool
    {
        return $this->prison === $prison && (self::activeLocations()[$this->id] ?? null) === $prison;
    }

    public function normalise(mixed $rows): array
    {
        if (! is_array($rows) || array_values($rows) !== $rows) {
            throw new PrayerTimePayloadException('Ugyldig liste fra Bønnetid.no.');
        }

        $days = [];
        foreach ($rows as $index => $row) {
            $date = is_array($row) ? ($row['date'] ?? null) : null;
            if (! is_string($date) || ! preg_match('/^(\d{2})-(\d{2})-(\d{4})$/D', $date, $parts)
                || substr($date, 3) !== $this->start->format('m-Y')
                || ! checkdate((int) $parts[2], (int) $parts[1], (int) $parts[3])
                || isset($days[$date])) {
                throw new PrayerTimePayloadException('Feil eller gjentatt dato i bønnetidene.', ['row_index' => $index]);
            }
            $this->checkLocation($row);
            foreach (self::FIELDS as $field) {
                // The API can omit nullable fields. Keep them visible as gaps.
                $row[$field] ??= null;
                if ($row[$field] !== null && (! is_string($row[$field])
                    || ! preg_match('/^(?:[01]?\d|2[0-3]):[0-5]\d(?::[0-5]\d(?:\.\d+)?)?$/D', $row[$field]))) {
                    throw new PrayerTimePayloadException('Ugyldig klokkeslett i bønnetidene.', [
                        'date' => $date, 'invalid_field' => $field,
                    ]);
                }
            }
            $days[$date] = $row;
        }
        ksort($days);

        return array_values($days);
    }

    private function checkLocation(array $row): void
    {
        $matched = false;
        if (isset($row['location_id']) && ! in_array($row['location_id'], [$this->id, (string) $this->id], true)) {
            throw new PrayerTimePayloadException('Feil steds-ID i bønnetidene.');
        }
        if (isset($this->location['district_code'], $row['district_code'])
            && $row['district_code'] !== $this->location['district_code']
            && $row['district_code'] !== ($this->location['legacy_district_code'] ?? null)) {
            throw new PrayerTimePayloadException('Feil kommunekode i bønnetidene.');
        }
        foreach (['location', 'kommune'] as $field) {
            $name = $row[$field] ?? '';
            if (is_string($name) && trim($name) === '') {
                continue;
            }
            if (! is_string($name) || ! in_array(mb_strtolower(trim($name)), $this->location['names'], true)) {
                throw new PrayerTimePayloadException('Stedet i bønnetidene avviker fra forventet sted.');
            }
            $matched = true;
        }
        if (! $matched && ($this->location['require_name'] ?? false)) {
            throw new PrayerTimePayloadException('Stedet i bønnetidene må bekreftes.');
        }
    }

    public function completeDates(array $days): array
    {
        $complete = [];
        foreach ($days as $day) {
            foreach (self::FIELDS as $field) {
                if ($day[$field] === null) {
                    continue 2;
                }
            }
            $complete[$day['date']] = true;
        }

        return $complete;
    }

    public function complete(array $days): bool
    {
        return count($this->completeDates($days)) === $this->start->daysInMonth;
    }

    private function minutes(array $day): array
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            [$hour, $minute] = explode(':', $day[$field]);
            $values[$field] = sprintf('%02d:%s', (int) $hour, $minute);
        }

        return $values;
    }

    /** Both inputs are complete, normalised months in calendar order. */
    public function differences(array $irn, array $local): array
    {
        $differences = [];
        foreach ($irn as $index => $day) {
            $expected = $this->minutes($local[$index]);
            foreach (array_diff_assoc($this->minutes($day), $expected) as $field => $value) {
                $differences[] = "{$day['date']} $field · IRN $value · Mihrab {$expected[$field]}";
            }
        }

        return $differences;
    }

    /** Kontroll C, etter normalise() og complete(). Sekunder er ikke med på arket. */
    public function minutesChecksum(array $days): string
    {
        $lines = [];
        foreach ($days as $day) {
            $parts = array_merge([substr($day['date'], 0, 2)], $this->minutes($day));
            $lines[] = implode('|', $parts);
        }

        return hash('sha256', implode("\n", $lines));
    }

    /** Never replace an existing day with a row that drops a known time. */
    public function supplement(array $old, array $incoming): array
    {
        $days = array_column($old, null, 'date');
        foreach ($incoming as $day) {
            $date = $day['date'];
            foreach (self::FIELDS as $field) {
                if (isset($days[$date][$field]) && $day[$field] === null) {
                    continue 2;
                }
            }
            $days[$date] = $day;
        }
        ksort($days);

        return array_values($days);
    }
}
