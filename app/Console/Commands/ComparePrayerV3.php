<?php

namespace App\Console\Commands;

use App\Services\PrayerMonth;
use App\Services\PrayerTimeService;
use Illuminate\Console\Command;

class ComparePrayerV3 extends Command
{
    protected $signature = 'prayer:v3-compare {year} {--prison=} {--method=}';
    protected $description = 'Sammenlign lagrede v3-kandidater med eksisterende kilder uten aktivering';

    public function handle(PrayerTimeService $service): int
    {
        $year = $this->argument('year');
        $prison = $this->option('prison');
        $method = $this->option('method');
        if (! ctype_digit((string) $year) || $year < 1000 || $year > 9999
            || ($prison && ! in_array($prison, PrayerMonth::activeLocations(), true))
            || ($method && ! in_array($method, ['nord', 'sor'], true))) return self::FAILURE;
        $missing = false;
        foreach (PrayerMonth::activeLocations() as $id => $slug) {
            if ($prison && $slug !== $prison) continue;
            foreach (range(1, 12) as $month) {
                $comparison = $service->compareV3(new PrayerMonth($id, (int) $year, $month), $method);
                $legacy = $comparison['legacy'] === null ? 'ingen komplett gammel cache' : count($comparison['legacy']).' avvik mot gammel cache';
                $reserve = $comparison['reserve'] ?? 'ingen reservesammenligning';
                $this->line(sprintf('%s %s-%02d: %s; %s; %s', $slug, $year, $month,
                    $comparison['candidate'] ? 'v3 komplett' : 'v3 mangler', $legacy, $reserve));
                foreach ($comparison['legacy'] ?? [] as $difference) $this->line('  '.str_replace(['IRN ', 'Mihrab '], ['v3 ', 'gammel IRN '], $difference));
                foreach ($comparison['reserveDifferences'] as $difference) $this->line('  '.$difference);
                $missing = $missing || ! $comparison['candidate'];
            }
        }
        return $missing ? self::FAILURE : self::SUCCESS;
    }
}
