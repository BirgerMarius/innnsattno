<?php

namespace App\Services;

class CarabaoCupService extends SchibstedCompetitionService
{
    protected function tournamentConfigKey(): string { return 'services.schibsted_sports.carabao_cup_tournament_id'; }
    protected function seasonConfigKey(): string { return 'services.schibsted_sports.carabao_cup_season_id'; }
    protected function cachePrefix(): string { return 'carabao_cup'; }
    protected function competitionLogName(): string { return 'Carabao Cup'; }
    protected function requiresStandings(): bool { return false; }

    public function normalizeCompetitionData(array $schedule, array $standings): array
    {
        $data = parent::normalizeCompetitionData($schedule, $standings);
        foreach (['matches', 'upcomingFixtures', 'recentResults'] as $key) {
            foreach ($data[$key] as &$match) {
                $match['round'] = match ($match['stage']) {
                    'quarterfinal' => 'Kvartfinale', 'semifinal' => 'Semifinale', 'final' => 'Finale',
                    default => $match['roundNumber'] ? 'Runde '.$match['roundNumber'] : 'Runde ikke oppgitt',
                };
                $match['stageName'] = $match['round'];
            }
            unset($match);
        }
        return $data;
    }
}
