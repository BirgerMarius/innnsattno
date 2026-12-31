<?php

namespace App\Console\Commands;

use App\Services\ExternalDataMonitor;
use App\Services\MihrabCertification;
use App\Services\PrayerMonth;
use App\Services\PrayerReserve;
use App\Services\PrayerTimeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class PrayerReserveCommand extends Command
{
    protected $signature = 'prayer:reserve {action=check : check, approve, activate eller monitor}';
    protected $description = 'Kontroller årsreserven for bønnetider eller opprett én eksplisitt årsmarkør';

    public function handle(PrayerReserve $reserve, PrayerTimeService $times, MihrabCertification $certification, ExternalDataMonitor $monitor): int
    {
        $action = $this->argument('action');
        if (! in_array($action, ['check', 'approve', 'activate', 'monitor'], true)) {
            return self::INVALID;
        }

        return Cache::lock('mihrab.control', 90)->block(5, function () use ($action, $reserve, $times, $certification, $monitor) {
            $scheduled = $action === 'monitor';
            $cert = $certification->check(! $scheduled);
            $ready = ! $cert['error'];
            if (! $ready) {
                $this->error($cert['error']);
            }
            $monitor->reserveCheck('mihrab-methods', 'norway', $cert['error']);
            $expiry = $reserve->expires();
            $now = now('Europe/Oslo');
            $expired = $now->gte($expiry);
            if ($scheduled && $now->gte($expiry->subDays(60))) {
                $monitor->reserveCheck('mihrab-utlop', 'norway', $expired
                    ? 'Verifisert periode for bønnetider er utløpt.'
                    : 'Verifisert periode for bønnetider utløper '.$expiry->format('d.m.Y H:i').'. Avklar neste år.');
            }
            if ($expired && ! $scheduled) {
                $this->error('Årsreserven er utløpt.');
                return self::FAILURE;
            }

            $filesReady = $this->checkFiles($reserve, $times, $monitor, $scheduled);
            if ($scheduled) {
                return self::SUCCESS;
            }
            if (! $ready || ! $filesReady) {
                return self::FAILURE;
            }
            $hash = config('prayer_reserve.manifest');
            $this->info("36 gyldige filer · 5 475 tider · SHA-256 $hash");
            if ($action === 'check') {
                return self::SUCCESS;
            }

            return $this->writeMarker($reserve, $action, $hash);
        });
    }

    private function checkFiles(PrayerReserve $reserve, PrayerTimeService $times, ExternalDataMonitor $monitor, bool $scheduled): bool
    {
        $ready = true;
        $now = now('Europe/Oslo');
        foreach (config('prayer_reserve.places') as $slug => $place) {
            $days = 0;
            foreach (range(1, 12) as $month) {
                $period = new PrayerMonth($place['id'], PrayerReserve::YEAR, $month);
                $status = $times->cachedMonth($period, ! $scheduled);
                $days += $status['valid'] ? $status['total'] : 0;
                $key = $slug.'-'.$period->start->format('Y-m');
                $issue = $period->approvedFor($slug) ? $reserve->issue($status) : 'Feil stedsidentitet.';
                $expired = $now->gte($reserve->expires($month === 1));
                if ($scheduled) {
                    $expected = ! $expired && ($status['approved'] || $status['active'] || $status['invalidMarker']);
                    if (! $expected && ! $status['conflict']) {
                        $issue = null;
                    }
                    if ($expected && ! $issue && in_array($status['failureKind'], [
                        'access_denied', 'configuration_error', 'invalid_json', 'invalid_payload', 'unexpected_error',
                    ], true)) {
                        $issue = 'IRN krever oppfølging. '.$status['error'];
                    }
                    $monitor->reserveCheck('mihrab-'.$slug, $key, $issue);
                    continue;
                }

                if (! $issue && $month === 1 && ! $expired && (! $status['approved'] || ! $status['active'])) {
                    $issue = 'Kontroller de opprinnelige januarmarkørene.';
                }
                if ($issue) {
                    $this->error("$key · $issue");
                    $ready = false;
                }
            }
            if (! $scheduled) {
                $this->line("$slug · $days av 365 dager");
            }
        }

        return $ready;
    }

    private function writeMarker(PrayerReserve $reserve, string $action, string $hash): int
    {
        $base = $reserve->annualBase();
        if ($action === 'activate' && ! $reserve->yearApproved()) {
            $this->error('Årsgodkjenning mangler.');
            return self::FAILURE;
        }
        if (is_link($base.'.active') || file_exists($base.'.active')) {
            $this->error('Aktiveringsmarkør finnes allerede.');
            return self::FAILURE;
        }
        $path = $base.($action === 'approve' ? '.approved' : '.active');
        $file = @fopen($path, 'xb');
        if (! $file) {
            $this->error('Kan ikke opprette markør. Ingen eksisterende fil overskrives.');
            return self::FAILURE;
        }
        try {
            if (! chmod($path, 0600) || fwrite($file, $hash."\n") !== 65) {
                $this->error('Kunne ikke skrive markør. Kontroller filen.');
                return self::FAILURE;
            }
        } finally {
            fclose($file);
        }
        $this->info("Opprettet $path");
        return self::SUCCESS;
    }
}
