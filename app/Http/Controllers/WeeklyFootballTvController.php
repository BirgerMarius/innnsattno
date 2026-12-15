<?php

namespace App\Http\Controllers;

use App\Services\TvGuideService;
use App\Services\WeeklyFootballTeamLogoService;
use Illuminate\Http\Request;

class WeeklyFootballTvController extends Controller
{
    private const STANDARD_COMPETITIONS = [
        'Premier League',
        'Eliteserien',
        'Champions League',
        'Nations League',
        'Carabao Cup',
    ];

    public function index(Request $request, TvGuideService $tvGuideService, WeeklyFootballTeamLogoService $teamLogos)
    {
        return $this->render('ringerike', $request, $tvGuideService, $teamLogos);
    }

    public function prisonIndex(string $prison, Request $request, TvGuideService $tvGuideService, WeeklyFootballTeamLogoService $teamLogos)
    {
        return $this->render($prison, $request, $tvGuideService, $teamLogos);
    }

    public function print(Request $request, TvGuideService $tvGuideService, WeeklyFootballTeamLogoService $teamLogos)
    {
        return $this->render($prison = 'ringerike', $request, $tvGuideService, $teamLogos, true);
    }

    public function prisonPrint(string $prison, Request $request, TvGuideService $tvGuideService, WeeklyFootballTeamLogoService $teamLogos)
    {
        return $this->render($prison, $request, $tvGuideService, $teamLogos, true);
    }

    private function render(string $prison, Request $request, TvGuideService $tvGuideService, WeeklyFootballTeamLogoService $teamLogos, bool $print = false)
    {
        $weekOffset = $request->query('uke') === 'neste' ? 1 : 0;
        $isCombinedOverview = $prison === 'kongsvinger';
        $showAll = $isCombinedOverview || $request->query('utvalg') === 'utvidet';
        $includeReplays = $request->query('visning') === 'repriser';
        $weeklyFootball = $tvGuideService->getWeeklyFootballMatches(
            now('Europe/Oslo'),
            $prison,
            'weekly-football-tv-print-'.$prison,
            $weekOffset,
        );
        if (! $showAll) {
            $weeklyFootball['matches'] = $this->standardCompetitions($weeklyFootball['matches']);
            $weeklyFootball['mondayNightMatches'] = $this->standardCompetitions($weeklyFootball['mondayNightMatches'] ?? []);
        }
        foreach (['matches', 'mondayNightMatches'] as $key) {
            $weeklyFootball[$key] = array_values(array_filter($weeklyFootball[$key] ?? [], fn (array $match) => $match['sourceBroadcastType'] === 'Vises direkte' || ($includeReplays && $match['sourceBroadcastType'] === 'Reprise')));
            foreach ($weeklyFootball[$key] as &$match) {
                $match['broadcastType'] = $match['sourceBroadcastType'];
                $match['statusLabel'] = $match['sourceBroadcastType'];
                $match['result'] = null;
            }
            unset($match);
        }
        $weeklyFootball['selectionLabel'] = $showAll ? 'Utvidet' : 'Standard';
        $weeklyFootball['selectionDescription'] = $isCombinedOverview
            ? 'Oversikten viser ukens fotballkamper på TV-kanalene som er tilgjengelige ved Kongsvinger fengsel. Velg denne eller neste uke, og åpne plakaten for utskrift.'
            : ($showAll
                ? 'Utskriften viser alle identifiserbare fotballkamper i TV-guiden i valgt uke, uavhengig av liga eller turnering.'
                : 'Utskriften viser TV-sendte kamper fra Eliteserien, Premier League, Nations League, Champions League og Carabao Cup i valgt uke.');
        $statusUpdates = array_filter(array_merge(
            array_column($weeklyFootball['matches'], 'sportsNextUpdatedAt'),
            array_column($weeklyFootball['mondayNightMatches'], 'sportsNextUpdatedAt'),
        ));
        $weeklyFootball['sportsNextLastUpdated'] = $statusUpdates !== []
            ? \Carbon\Carbon::parse(min($statusUpdates))->setTimezone('Europe/Oslo')
            : null;
        $weeklyFootball['matches'] = $this->withTeamLogos($weeklyFootball['matches'], $teamLogos);
        $weeklyFootball['mondayNightMatches'] = $this->withTeamLogos($weeklyFootball['mondayNightMatches'] ?? [], $teamLogos);

        return view($print ? 'weekly-football-tv.print' : 'weekly-football-tv.index', compact('weeklyFootball', 'prison', 'weekOffset', 'showAll', 'isCombinedOverview', 'includeReplays'));
    }

    private function standardCompetitions(array $matches): array
    {
        return array_values(array_filter($matches, fn (array $match) => in_array($match['competition'], self::STANDARD_COMPETITIONS, true)));
    }

    private function withTeamLogos(array $matches, WeeklyFootballTeamLogoService $teamLogos): array
    {
        foreach ($matches as &$match) {
            $match = array_merge($match, $teamLogos->logosFor($match['competition'], $match['name']));
        }
        unset($match);

        return $matches;
    }
}
