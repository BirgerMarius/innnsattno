<?php

namespace App\Http\Controllers;

use App\Services\SchibstedCompetitionService;
use App\Services\TvGuideService;
use Illuminate\Support\Carbon;

abstract class UefaCompetitionController extends Controller
{
    public function __construct(protected SchibstedCompetitionService $competitionService, private TvGuideService $tvGuideService)
    {
    }

    abstract protected function competitionName(): string;

    abstract protected function routePrefix(): string;

    protected function isCup(): bool { return false; }

    public function index()
    {
        $competition = $this->competitionService->getCompetitionData();
        $matches = $this->matchesForDisplay($competition['matches']);
        $upcomingFixtures = array_values(array_filter($matches, fn (array $match) => !$match['isFinished'] && ! in_array($match['status'] ?? '', ['inprogress', 'in_progress', 'live', 'abandoned', 'interrupted', 'postponed', 'cancelled', 'canceled'], true)
            && (!$match['startsAt'] || $match['startsAt']->greaterThanOrEqualTo(now('Europe/Oslo')->startOfDay()))));
        $recentResults = array_values(array_filter($matches, fn (array $match) => $match['isFinished']));

        usort($upcomingFixtures, fn (array $a, array $b) => strcmp((string) $a['sortDate'], (string) $b['sortDate']));
        usort($recentResults, fn (array $a, array $b) => strcmp((string) $b['sortDate'], (string) $a['sortDate']));

        return view('champions-league.index', array_merge($this->viewData($competition['seasonName'] ?? null), [
            'liveMatches' => $competition['liveMatches'] ?? [],
            'otherMatches' => $competition['otherMatches'] ?? [],
            'prison' => $this->prison(),
            'standings' => $competition['standings'],
            // Old cache entries created before grouped standings were added
            // still contain the flat table. Treat them as an empty group list
            // instead of turning a public prison page into a 500 response.
            'standingsGroups' => $competition['standingsGroups'] ?? [],
            'upcomingFixtures' => array_slice($upcomingFixtures, 0, 12),
            'upcomingFixturesByDate' => collect(array_slice($upcomingFixtures, 0, 12))->groupBy('dateLabel'),
            'recentResults' => array_slice($recentResults, 0, 12),
            'recentResultsByDate' => collect(array_slice($recentResults, 0, 12))->groupBy('dateLabel'),
            'lastUpdated' => $competition['lastUpdated'],
            'apiConfigured' => $competition['apiConfigured'],
            'apiError' => $competition['apiError'],
            'usingStaleData' => $competition['usingStaleData'],
            'showingLeaguePhase' => $this->leaguePhaseHasStarted($competition['matches']),
            'knockoutRounds' => $this->competitionService->buildKnockoutRounds($competition['matches']),
            'tvMatches' => $this->tvMatches(3, $this->routePrefix().'-tv-screen', $this->prison()),
        ]));
    }

    public function print()
    {
        $printData = $this->competitionService->getPrintData($this->competitionName());

        return view('champions-league.print', array_merge($printData, $this->viewData($printData['seasonName'] ?? null), [
            'returnUrl' => '/'.$this->prison().'/'.$this->routePrefix(),
            'knockoutRounds' => $this->competitionService->buildKnockoutRounds($printData['matches']),
            'tvMatches' => $this->tvMatches(3, $this->routePrefix().'-tv-print', $this->prison()),
        ]));
    }

    public function team(string|int $prisonOrTeamId, ?int $teamId = null)
    {
        $teamId ??= (int) $prisonOrTeamId;
        $teamSeason = $this->competitionService->getTeamPhaseData($teamId, $this->competitionName(), ['group']);
        abort_unless($teamSeason, 404);

        [$results, $fixtures] = $this->splitLeaguePhaseMatches($teamSeason['teamMatches']);
        $allTeamMatches = $this->competitionService->getTeamSeasonData($teamId, $this->competitionName())['teamMatches'] ?? [];
        $liveOutsidePhase = array_values(array_filter($allTeamMatches, fn ($match) => ! $this->isLeaguePhase($match) && in_array($match['status'] ?? '', ['inprogress', 'in_progress', 'live'], true)));

        return view('champions-league.team', array_merge($teamSeason, $this->viewData($teamSeason['seasonName'] ?? null), [
            'liveOutsidePhase' => $liveOutsidePhase,
            'results' => $results,
            'fixtures' => $fixtures,
            'tvMatches' => $this->tvMatches(1, $this->routePrefix().'-team-tv-screen', $this->prison()),
            'teamPrintUrl' => '/'.$this->prison().'/'.$this->routePrefix().'/lag/'.$teamId.'/print',
        ]));
    }

    public function teamPrint(string|int $prisonOrTeamId, ?int $teamId = null)
    {
        $teamId ??= (int) $prisonOrTeamId;
        $teamSeason = $this->competitionService->getTeamPhaseData($teamId, $this->competitionName(), ['group']);
        abort_unless($teamSeason, 404);

        $allTeamMatches = $this->competitionService->getTeamSeasonData($teamId, $this->competitionName())['teamMatches'] ?? [];
        $teamSeason['teamMatches'] = array_merge($teamSeason['teamMatches'], array_values(array_filter($allTeamMatches, fn ($match) => ! $this->isLeaguePhase($match) && in_array($match['status'] ?? '', ['inprogress', 'in_progress', 'live'], true))));
        return view('football.team-print', array_merge($teamSeason, $this->viewData($teamSeason['seasonName'] ?? null), [
            'teamUrl' => '/'.$this->prison().'/'.$this->routePrefix().'/lag/'.$teamId,
            'backUrl' => '/'.$this->prison().'/'.$this->routePrefix(),
            'tvMatches' => $this->tvMatches(1, $this->routePrefix().'-team-tv-print', $this->prison()),
        ]));
    }

    private function viewData(?string $seasonName = null): array
    {
        return [
            'competitionName' => $this->competitionName(),
            'seasonLabel' => app(\App\Services\FootballSeasonLabelFormatter::class)->season($seasonName ?? 'Sesong-ID: '.$this->competitionService->seasonId()),
            'competitionRoute' => $this->routePrefix().'.index',
            'printRoute' => $this->routePrefix().'.print',
            'teamRoute' => $this->routePrefix().'.team',
            'teamPrintRoute' => $this->routePrefix().'.team.print',
            'competitionUrl' => '/'.$this->prison().'/'.$this->routePrefix(),
            'isCup' => $this->isCup(),
        ];
    }

    private function matchesForDisplay(array $matches): array
    {
        if (!$this->leaguePhaseHasStarted($matches)) {
            return $matches;
        }

        return array_values(array_filter($matches, fn (array $match) => $this->isLeaguePhase($match)));
    }

    private function leaguePhaseHasStarted(array $matches): bool
    {
        $now = now('Europe/Oslo');

        foreach ($matches as $match) {
            if ($this->isLeaguePhase($match) && ($match['isFinished'] || ($match['startsAt'] instanceof Carbon && $match['startsAt']->lessThanOrEqualTo($now)))) {
                return true;
            }
        }

        return false;
    }

    private function isLeaguePhase(array $match): bool
    {
        return ($match['phaseType'] ?? null) === 'group' || ($match['phase'] ?? null) === 'group';
    }

    private function splitLeaguePhaseMatches(array $matches): array
    {
        return [
            array_values(array_filter($matches, fn (array $match) => $match['isFinished'])),
            array_values(array_filter($matches, fn (array $match) => !$match['isFinished'] && ! in_array($match['status'] ?? '', ['inprogress', 'in_progress', 'live'], true))),
        ];
    }

    private function prison(): string { return app(\App\Services\PrisonContext::class)->prison()['slug']; }

    private function tvMatches(int $limit, string $operation, string $prison = 'ringerike'): array
    {
        return $this->tvGuideService->getUpcomingCompetitionMatches(
            now('Europe/Oslo'), $this->routePrefix(), $operation, $limit, false, $prison,
        );
    }
}
