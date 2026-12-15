<?php

namespace App\Http\Controllers;

use App\Services\PremierLeagueService;
use App\Services\TvGuideService;
use App\Services\FootballSeasonLabelFormatter;

class PremierLeagueController extends Controller
{
    private PremierLeagueService $premierLeagueService;

    public function __construct(
        PremierLeagueService $premierLeagueService,
        private TvGuideService $tvGuideService,
        private FootballSeasonLabelFormatter $footballSeasonLabels,
    )
    {
        $this->premierLeagueService = $premierLeagueService;
    }

    public function index()
    {
        $competition = $this->premierLeagueService->getCompetitionData();

        return view('premier-league.index', [
            'prison' => $this->prison(),
            'standings' => $competition['standings'],
            'liveMatches' => $competition['liveMatches'] ?? [],
            'otherMatches' => $competition['otherMatches'] ?? [],
            'upcomingFixtures' => $competition['upcomingFixtures'],
            'upcomingFixturesByDate' => collect($competition['upcomingFixtures'])->groupBy('dateLabel'),
            'recentResults' => $competition['recentResults'],
            'recentResultsByDate' => collect($competition['recentResults'])->groupBy('dateLabel'),
            'lastUpdated' => $competition['lastUpdated'],
            'apiConfigured' => $competition['apiConfigured'],
            'apiError' => $competition['apiError'],
            'usingStaleData' => $competition['usingStaleData'],
            'seasonName' => $this->footballSeasonLabels->season($competition['seasonName'] ?? null),
            'seasonId' => $competition['seasonId'] ?? $this->premierLeagueService->seasonId(),
            'tv3Plus' => $this->tv3PlusMatches(3, 'premier-league-tv3-plus-screen', $this->prison(), $competition['matches'] ?? []),
        ]);
    }

    public function test()
    {
        $competition = $this->premierLeagueService->getCompetitionData();

        return view('premier-league.test', [
            'tournamentId' => $this->premierLeagueService->tournamentId(),
            'seasonId' => $this->premierLeagueService->seasonId(),
            'endpoints' => $this->premierLeagueService->endpoints(),
            'apiConfigured' => $competition['apiConfigured'],
            'apiError' => $competition['apiError'],
            'usingStaleData' => $competition['usingStaleData'],
            'standingCount' => count($competition['standings']),
            'fixtureCount' => count($competition['upcomingFixtures']),
            'resultCount' => count($competition['recentResults']),
            'lastUpdated' => $competition['lastUpdated'],
        ]);
    }

    public function print()
    {
        $printData = $this->premierLeagueService->getPrintData('Premier League');
        $printData['seasonName'] = $this->footballSeasonLabels->season($printData['seasonName'] ?? null);
        return view('football.competition-print', array_merge(
            $printData,
            [
                'returnUrl' => '/'.$this->prison().'/premier-league?visning='.urlencode(request()->query('visning') === 'repriser' ? 'repriser' : 'direkte'),
                'tv3Plus' => $this->tv3PlusMatches(3, 'premier-league-tv3-plus-print', $this->prison(), $printData['matches'] ?? []),
            ],
        ));
    }

    public function team(string|int $prisonOrTeamId, ?int $teamId = null)
    {
        $teamId ??= (int) $prisonOrTeamId;
        $teamSeason = $this->premierLeagueService->getTeamSeasonData($teamId, 'Premier League');
        abort_unless($teamSeason, 404);
        $teamSeason['seasonName'] = $this->footballSeasonLabels->season($teamSeason['seasonName'] ?? null);

        return view('football.team', array_merge($teamSeason, [
            'backUrl' => '/'.$this->prison().'/premier-league',
            'printUrl' => '/'.$this->prison().'/premier-league/lag/'.$teamId.'/utskrift',
        ]));
    }

    public function teamPrint(string|int $prisonOrTeamId, ?int $teamId = null)
    {
        $teamId ??= (int) $prisonOrTeamId;
        $teamSeason = $this->premierLeagueService->getTeamSeasonData($teamId, 'Premier League');
        abort_unless($teamSeason, 404);
        $teamSeason['seasonName'] = $this->footballSeasonLabels->season($teamSeason['seasonName'] ?? null);

        return view('football.team-print', array_merge($teamSeason, [
            'backUrl' => '/'.$this->prison().'/premier-league',
            'teamUrl' => '/'.$this->prison().'/premier-league/lag/'.$teamId,
            'tv3Plus' => $this->tv3PlusMatches(1, 'premier-league-team-tv-print', $this->prison()),
        ]));
    }

    private function prison(): string { return app(\App\Services\PrisonContext::class)->prison()['slug']; }
    private function tv3PlusMatches(int $limit, string $operation = 'premier-league-tv3-plus-print', string $prison = 'ringerike', array $fixtures = []): array
    {
        $data = $this->tvGuideService->getUpcomingPremierLeagueOnTv3Plus(
            now('Europe/Oslo'),
            $operation,
            $limit, false, $prison,
        );
        $includeReplays = request()->query('visning') === 'repriser';
        $data['matches'] = array_values(array_filter($data['matches'], fn (array $match) => $match['sourceBroadcastType'] === 'Vises direkte' || ($includeReplays && $match['sourceBroadcastType'] === 'Reprise')));
        foreach ($data['matches'] as &$match) $match['broadcastType'] = $match['sourceBroadcastType'];
        unset($match);
        $data['unresolved'] = $data['unresolved'] ?? [];
        foreach ($data['unresolved'] as &$broadcast) {
            $broadcast['candidates'] = array_values(array_filter($fixtures, function (array $fixture) use ($broadcast) {
                $kickoff = $fixture['startsAt'] ?? null;
                return $kickoff instanceof \Carbon\CarbonInterface
                    && ! empty($fixture['homeTeam']) && ! empty($fixture['awayTeam'])
                    && ! ($fixture['isFinished'] ?? false)
                    && $kickoff->betweenIncluded($broadcast['startsAt']->copy()->subMinutes(30), $broadcast['startsAt']->copy()->addMinutes(90));
            }));
        }
        unset($broadcast);
        return $data;
    }
}
