<?php

namespace App\Console\Commands;

use App\Services\PrayerMonth;
use App\Services\PrayerV3Service;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SyncPrayerV3 extends Command
{
    protected $signature = 'prayer:v3-sync {--year=} {--month=} {--prison=} {--method=} {--resume} {--scheduled}';
    protected $description = 'Hent og kontroller komplette bønnetidsmåneder fra IRN v3';

    public function handle(PrayerV3Service $service): int
    {
        $today = now('Europe/Oslo');
        $year = $this->option('year') ?: $today->year;
        $month = $this->option('month');
        $slug = $this->option('prison');
        $method = $this->option('method');
        if (! ctype_digit((string) $year) || $year < 1000 || $year > 9999
            || ($month !== null && (! ctype_digit((string) $month) || $month < 1 || $month > 12))
            || ($slug && ! in_array($slug, PrayerMonth::activeLocations(), true))
            || ($method && ! in_array($method, ['nord', 'sor'], true))) {
            $this->error('Ugyldig år, måned, fengsel eller metode.');
            return self::FAILURE;
        }
        $lock = Cache::lock('prayer-v3.sync', 7200);
        if (! $lock->get()) { $this->error('En innhenting pågår allerede.'); return self::FAILURE; }
        try {
            $years = [(int) $year];
            if ($this->option('scheduled') && ! $this->option('year') && $today->month >= config('prayer_v3.next_year_from_month', 10)) $years[] = $today->year + 1;
            $failed = false;
            foreach ($years as $y) foreach (PrayerMonth::activeLocations() as $id => $place) {
                if ($slug && $slug !== $place) continue;
                foreach ($month ? [(int) $month] : range(1, 12) as $m) {
                    $period = new PrayerMonth($id, $y, $m);
                    if ($this->option('resume') && $service->read($period, $method)) continue;
                    $ok = $service->sync($period, $method);
                    $this->line(sprintf('%s %04d-%02d: %s', $place, $y, $m, $ok ? 'OK' : 'FEIL'));
                    $failed = $failed || ! $ok;
                }
            }
            return $failed ? self::FAILURE : self::SUCCESS;
        } finally { $lock->release(); }
    }
}
