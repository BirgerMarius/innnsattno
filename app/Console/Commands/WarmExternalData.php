<?php

namespace App\Console\Commands;

use App\Services\ChampionsLeagueService;
use App\Services\CarabaoCupService;
use App\Services\BundesligaService;
use App\Services\ConferenceLeagueService;
use App\Services\EliteserienService;
use App\Services\EuropaLeagueService;
use App\Services\FootballWorldCupService;
use App\Services\NationsLeagueService;
use App\Services\LaLigaService;
use App\Services\ObosLigaenService;
use App\Services\PremierLeagueService;
use App\Services\TvGuideService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class WarmExternalData extends Command
{
    protected $signature = 'external-data:warm {--prison= : Forhåndshent TV-guide for ett fengsel (ringerike, ilseng eller kongsvinger)}';
    protected $description = 'Forhåndshent TV- og fotballdata og rapporter datadekning';

    public function handle(TvGuideService $tv): int
    {
        if (! Schema::hasTable('external_data_checks')) {
            $this->error('Kjør databasemigreringene før forhåndshenting.');
            return self::FAILURE;
        }

        $rows = [];
        $failed = false;
        $prison = $this->option('prison');
        if ($prison !== null && ! array_key_exists($prison, config('prisons.all', []))) {
            $this->error('Ukjent fengsel: '.$prison.'.');

            return self::INVALID;
        }
        $today = now('Europe/Oslo')->startOfDay();
        $dates = [$today->copy()];
        for ($i = 1; $i <= 8; $i++) $dates[] = $today->copy()->subDays($i);
        // A league TV box includes next week's night to Monday. On a Monday
        // that is fourteen days ahead, so keep the cache horizon inclusive.
        for ($i = 1; $i <= 14; $i++) $dates[] = $today->copy()->addDays($i);
        $selections = TvGuideService::prisonChannelSelections();
        if ($prison !== null) {
            $selections = [$prison => $selections[$prison]];
        }
        foreach ($dates as $date) {
            foreach ($selections as $selection => $channels) {
                $ok = $tv->refreshSchedule($date, $channels, $selection);
                $available = collect($tv->getSchedule($date, $channels, $selection))->contains(fn ($channel) => ! empty($channel['listings']));
                $status = ! $ok ? ($available ? 'Feil, reservedata beholdt' : 'Feil, data mangler')
                    : ($tv->refreshDeferred($date, $channels, $selection) ? 'Reservedata beholdt; tomt kildesvar' : ($available ? 'Oppdatert' : ($date->gt($today) ? 'Ingen programmer publisert' : 'Data mangler')));
                $rows[] = [$selection.' '.$date->toDateString(), $status];
                $failed = $failed || ! $ok || (! $date->gt($today) && ! $available);
            }
        }
        if ($prison !== null) {
            $this->table(['Datadekning', 'Resultat'], $rows);
            if ($failed) {
                $this->error('Noen TV-hentinger feilet eller mangler data. Scheduleren prøver på nytt.');

                return self::FAILURE;
            }
            $this->info('Forhåndshenting av TV-guide fullført.');

            return self::SUCCESS;
        }
        foreach ([PremierLeagueService::class, EliteserienService::class, ObosLigaenService::class, LaLigaService::class, BundesligaService::class, ChampionsLeagueService::class, EuropaLeagueService::class, ConferenceLeagueService::class, NationsLeagueService::class, CarabaoCupService::class] as $class) {
            $service = app($class);
            $ok = $service->refreshCompetitionData();
            $data = $service->getCompetitionData();
            $available = ! empty($data['sourceFetchedAt']) || ! empty($data['matches']) || ! empty($data['standings']) || ! empty($data['upcomingFixtures']);
            $rows[] = [$service->competitionKey(), $ok ? 'Oppdatert' : ($available ? 'Feil eller låst; reservedata beholdt' : 'Feil eller låst; data mangler')];
            $failed = $failed || ! $ok;
        }
        foreach (['schedule', 'standings'] as $endpoint) {
            $worldCup = app(FootballWorldCupService::class);
            $ok = $worldCup->refreshEndpoint($endpoint);
            $data = $worldCup->getData()[$endpoint];
            $available = ! empty($data[$endpoint === 'schedule' ? 'events' : 'standings']);
            $rows[] = ['world-cup-'.$endpoint, $ok ? 'Oppdatert' : ($available ? 'Feil eller låst; reservedata beholdt' : 'Feil eller låst; data mangler')];
            $failed = $failed || ! $ok;
        }
        $this->table(['Datadekning', 'Resultat'], $rows);
        if ($failed) {
            $this->error('Noen hentinger feilet eller mangler data. Scheduleren prøver på nytt.');
            return self::FAILURE;
        }
        $this->info('Forhåndshenting fullført.');
        return self::SUCCESS;
    }
}
