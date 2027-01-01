<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Source checks and cached prayer coverage. Never fetch external data here. */
class AdminExternalDataStatusService
{
    public function __construct(
        private PrayerTimeService $prayerTimes,
        private PrayerReserve $reserve,
        private MihrabCertification $certification,
    )
    {
    }

    public function dashboard(): array
    {
        $checks = Schema::hasTable('external_data_checks')
            ? DB::table('external_data_checks')->whereNotIn('service', ['tv-guide-vg', 'tv-guide-vg-channel'])->get()
            : collect();

        $rows = [];
        $prayerLocations = PrayerMonth::activeLocations();
        foreach (config('prisons.all', []) as $slug => $prison) {
            $name = $prison['name'] ?? $slug;
            $rows[] = $this->row('Værvarsel', $name, (bool) ($prison['features']['weather'] ?? false), $checks->where('service', 'met-weather')->where('coverage_key', $slug));
            $rows[] = $this->row('Lokale nyheter', $name, (bool) ($prison['features']['local_news'] ?? false), $checks->filter(fn ($check) => str_starts_with($check->service, 'local-news-'.$slug.'-')));

            $location = $prison['prayer_location_id'] ?? null;
            $enabled = $prison['features']['prayer'] ?? false;
            $active = $checks->where('service', 'bonnetid-no')->filter(fn ($check) =>
                ($prayerLocations[$location] ?? null) === $slug
                && str_starts_with($check->coverage_key, $location.'-')
                && (! $check->active_until || Carbon::parse($check->active_until)->gte(now())));
            if (config('prayer_v3.active')) {
                $method = $prison['prayer_v3']['method'] ?? '';
                $code = $prison['prayer_v3']['code'] ?? '';
                $active = $checks->where('service', 'bonnetid-v3')->filter(fn ($check) =>
                    str_starts_with($check->coverage_key, $slug.'.'.$code.'.'.$method.'.'));
            } else {
                $this->prayerTimes->applyReserveCoverage($active);
            }
            $row = $this->row('Bønnetider', $name, $enabled, $active);
            if ($enabled) {
                $row['suppressed'] = $active->filter(fn ($check) => $check->suppressed ?? false)->count();
                $row['reserveYear'] = $this->year($slug);
                $row['v3'] = $this->v3($slug);
                $current = now('Europe/Oslo')->startOfMonth();
                foreach ([$current, $current->copy()->addMonth()] as $date) {
                    $period = PrayerMonth::forPrison($slug, $date->year, $date->month);
                    $row['months'][] = $this->prayerTimes->cachedMonth($period);
                }
            }
            $rows[] = $row;
        }

        $rows[] = $this->row('Fotballdata', null, true, $checks->where('service', 'sportsnext'));
        $rows[] = $this->row('Navnedager', null, true, $checks->where('service', 'namedays-webapi'));
        $rows[] = $this->row('Dagen i dag', null, true, $checks->filter(fn ($check) => in_array($check->service, ['wikipedia-on-this-day', 'wikidata-entities'], true)));
        $rows[] = $this->row('Kriminalomsorgsnyheter', null, true, $checks->filter(fn ($check) => str_starts_with($check->service, 'correctional-news-')));

        return $rows;
    }

    private function v3(string $slug): array
    {
        $config = config("prisons.all.$slug.prayer_v3", []);
        $result = ['active' => (bool) config('prayer_v3.active'), 'method' => $config['method'] ?? 'ikke konfigurert', 'months' => collect()];
        if (! Schema::hasTable('prayer_v3_months')) return $result;
        $result['months'] = DB::table('prayer_v3_months')->where('prison', $slug)
            ->where('location_code', $config['code'] ?? '')->where('method', $config['method'] ?? '')
            ->orderBy('year')->orderBy('month')->get()->map(function ($month) {
                $month->days = DB::table('prayer_v3_days')->where('month_id', $month->id)->count();
                $month->corrections = DB::table('prayer_v3_corrections')->where('month_id', $month->id)->count();
                return $month;
            });
        return $result;
    }

    private function year(string $slug): array
    {
        $months = [];
        $days = 0;
        foreach (range(1, 12) as $number) {
            $period = PrayerMonth::forPrison($slug, PrayerReserve::YEAR, $number);
            $status = $this->prayerTimes->cachedMonth($period);
            $days += $status['valid'] ? $status['total'] : 0;
            unset($status['days']);
            $months[] = $status;
        }

        return [
            'months' => $months, 'days' => $days, 'cert' => $this->certification->status(),
            'expires' => $this->reserve->expires(), 'january' => $this->reserve->expires(true),
        ];
    }

    private function row(string $service, ?string $prison, bool $enabled, $checks): array
    {
        $latestAttempt = $checks->filter(fn ($check) => $check->last_check_at)->sortByDesc('last_check_at')->first();
        $latestSuccess = $checks->filter(fn ($check) => $check->last_success_at)->sortByDesc('last_success_at')->first();
        $missing = $checks->contains(fn ($check) => (int) $check->failure_count > 0 && ! (bool) $check->usable);
        $fallback = ! $missing && $checks->contains(fn ($check) => (int) $check->failure_count > 0 && (bool) $check->usable);

        [$status, $detail] = ! $enabled
            ? ['Deaktivert', 'Tjenesten er deaktivert i fengselsregisteret.']
            : ($checks->isEmpty()
                ? ['Ikke registrert', 'Ingen lagret kontrollhistorikk ennå.']
                : ($missing
                    ? ['Data mangler', 'Minst én kontroll mangler brukbare data og trenger oppfølging.']
                    : ($fallback
                        ? ['Brukbare reservedata', 'Siste kildeforsøk har feil, men cache eller reserve gir fortsatt brukbare data.']
                        : ['Kilden svarer', 'Siste registrerte kildeforsøk var vellykket.'])));

        return [
            'service' => $service,
            'prison' => $prison,
            'enabled' => $enabled,
            'checks' => $checks,
            'last_attempt_at' => $latestAttempt?->last_check_at ? Carbon::parse($latestAttempt->last_check_at)->timezone('Europe/Oslo') : null,
            'last_success_at' => $latestSuccess?->last_success_at ? Carbon::parse($latestSuccess->last_success_at)->timezone('Europe/Oslo') : null,
            'status' => $status,
            'detail' => $detail,
            'cadence' => $this->cadence(),
        ];
    }

    private function cadence(): string
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'external-data:check-others'));

        return $event && $event->expression === '*/5 * * * *'
            ? 'Scheduler hvert 5. minutt; kilde hentes ved behov.'
            : 'Se planlagt scheduler.';
    }
}
