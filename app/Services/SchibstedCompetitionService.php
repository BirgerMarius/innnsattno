<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;
use UnexpectedValueException;

abstract class SchibstedCompetitionService
{
    private const TIMEZONE = 'Europe/Oslo';
    private const UPCOMING_LIMIT = 12;
    private const RESULTS_LIMIT = 12;

    protected function requiresStandings(): bool { return true; }

    public function __construct(private ?ExternalDataFailureNotifier $notifier = null)
    {
    }

    public function getCompetitionData(): array
    {
        $seasonId = $this->seasonId();
        if (!$seasonId) {
            return $this->emptyCompetitionData(false, false);
        }
        $cached = Cache::get($this->lastGoodCacheKey($seasonId));
        if (! is_array($cached)) {
            return $this->emptyCompetitionData(true, false);
        }
        if (! is_string($cached['sourceFetchedAt'] ?? null)) {
            $cached['lastUpdated'] = null;
            $cached['usingStaleData'] = true;
            $cached['apiError'] = true;
        } elseif (Carbon::parse($cached['sourceFetchedAt'])->lte(now()->subMinutes((int) config('external_data.max_age_minutes.football', 360)))) {
            $cached['usingStaleData'] = true;
            $cached['apiError'] = true;
        }
        $cached['liveMatches'] = array_values(array_filter($cached['matches'] ?? [], fn ($match) => in_array($match['status'] ?? '', ['inprogress', 'in_progress', 'live'], true)));
        $cached['otherMatches'] = array_values(array_filter($cached['matches'] ?? [], fn ($match) => in_array($match['status'] ?? '', ['abandoned', 'interrupted', 'postponed', 'cancelled', 'canceled'], true)));
        $cached['upcomingFixtures'] = array_values(array_filter($cached['upcomingFixtures'] ?? [], fn ($match) => ! in_array($match['status'] ?? '', ['inprogress', 'in_progress', 'live', 'abandoned', 'interrupted', 'postponed', 'cancelled', 'canceled'], true)));
        return $cached;
    }

    /** Only scheduler calls this: a refresh must actually check both endpoints. */
    public function refreshCompetitionData(): bool
    {
        $seasonId = $this->seasonId();
        if (! $seasonId) {
            return false;
        }
        $key = $this->cachePrefix().'-'.$seasonId;
        $lock = Cache::lock('fetch.sportsnext.'.$key, 60);
        if (! $lock->get()) {
            return false;
        }
        $cached = Cache::get($this->lastGoodCacheKey($seasonId));
        $coverageLabel = $this->competitionLogName().($this->requiresStandings() ? ' – kamper og tabell' : ' – kamper');
        try {
            $schedule = $this->fetchSeasonEndpoint($seasonId, 'schedule', true);
            $standings = $this->requiresStandings() ? $this->fetchSeasonEndpoint($seasonId, 'standings', true) : ['standings' => []];
            if (! is_array($schedule['events'] ?? null) || ! is_array($standings['standings'] ?? null)) {
                throw new UnexpectedValueException('SportsNext mangler kamp- eller tabelldata.');
            }
            if ($schedule['events'] === [] && $standings['standings'] === []) {
                throw new UnexpectedValueException('SportsNext mangler brukbare kamp- og tabelldata.');
            }
            $data = $this->normalizeCompetitionData($schedule, $standings);
            $data['lastUpdated'] = now(self::TIMEZONE);
            $data['sourceFetchedAt'] = now()->toIso8601String();
            Cache::forever($this->lastGoodCacheKey($seasonId), $data);
            ($this->notifier ?? app(ExternalDataFailureNotifier::class))->reportSuccess('sportsnext-competition', $this->cachePrefix());
            app(ExternalDataMonitor::class)->checked('sportsnext', $key, 'football', $coverageLabel, true, true, true);
            return true;
        } catch (Throwable $exception) {
            $this->logApiFailure($exception);
            app(ExternalDataMonitor::class)->checked('sportsnext', $key, 'football', $coverageLabel, true, false, is_array($cached), $exception->getMessage());
            if (is_array($cached)) {
                $cached['apiError'] = true;
                $cached['usingStaleData'] = true;
                Cache::forever($this->lastGoodCacheKey($seasonId), $cached);
            }
            return false;
        } finally {
            $lock->release();
        }
    }

    public function getStandings(): array
    {
        return $this->getCompetitionData()['standings'];
    }

    public function getUpcomingFixtures(): array
    {
        return $this->getCompetitionData()['upcomingFixtures'];
    }

    public function getRecentResults(): array
    {
        return $this->getCompetitionData()['recentResults'];
    }

    public function getLastUpdated(): ?Carbon
    {
        return $this->getCompetitionData()['lastUpdated'];
    }

    /**
     * Existing SportsNext data is reused by the TV poster without triggering
     * a new request. Names and IDs originate in the same cached season payload.
     */
    public function cachedTeams(): array
    {
        $seasonId = $this->seasonId();
        if (! $seasonId) {
            return [];
        }

        $cached = Cache::get($this->lastGoodCacheKey($seasonId));

        return is_array($cached) && is_array($cached['teams'] ?? null) ? $cached['teams'] : [];
    }

    public function competitionNameForCache(): string
    {
        return $this->competitionLogName();
    }

    public function competitionKey(): string
    {
        return $this->cachePrefix().'-'.$this->seasonId();
    }

    /** Return all scheduled matches in the ISO calendar week (Monday–Sunday). */
    public function matchesForCalendarWeek(array $matches, ?Carbon $now = null): array
    {
        $now = ($now ?: now(self::TIMEZONE))->copy()->timezone(self::TIMEZONE);
        $weekStart = $now->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $now->copy()->endOfWeek(Carbon::SUNDAY);

        $matches = array_values(array_filter($matches, function (array $match) use ($weekStart, $weekEnd) {
            return ($match['startsAt'] ?? null) instanceof Carbon
                && $match['startsAt']->betweenIncluded($weekStart, $weekEnd);
        }));

        usort($matches, fn (array $a, array $b) => $a['startsAt']->getTimestamp() <=> $b['startsAt']->getTimestamp());

        return $matches;
    }

    /**
     * Group non-qualifying cup matches into data-driven knockout rounds.
     * The output deliberately mirrors SportsNext stages instead of imposing a
     * competition-specific bracket, so it can be reused for UEFA competitions.
     */
    public function buildKnockoutRounds(array $matches): array
    {
        $rounds = [];

        foreach ($matches as $match) {
            if (!$this->isKnockoutMatch($match)) {
                continue;
            }

            $roundKey = implode('|', [
                $match['phase'] ?? '',
                $match['stage'] ?? '',
                $match['stageName'] ?? '',
                $match['roundNumber'] ?? '',
            ]);
            $rounds[$roundKey]['label'] = $match['stageName'] ?: ($match['stage'] ?: 'Sluttspill');
            $rounds[$roundKey]['phase'] = $match['phase'] ?? null;
            $rounds[$roundKey]['stage'] = $match['stage'] ?? null;
            $rounds[$roundKey]['roundNumber'] = $match['roundNumber'] ?? null;

            $teamIds = [$match['homeTeamId'], $match['awayTeamId']];
            sort($teamIds);
            $tieKey = implode('-', $teamIds);
            $rounds[$roundKey]['ties'][$tieKey][] = $match;
        }

        foreach ($rounds as &$round) {
            $round['ties'] = array_values(array_map(function (array $legs) {
                usort($legs, fn (array $a, array $b) => strcmp((string) $a['sortDate'], (string) $b['sortDate']));
                $latestLeg = end($legs) ?: [];
                $winnerTeamId = $latestLeg['winnerTeamId'] ?? null;
                $winnerTeamName = null;

                foreach ($legs as $leg) {
                    if ($winnerTeamId === ($leg['homeTeamId'] ?? null)) {
                        $winnerTeamName = $leg['homeTeam'] ?? null;
                        break;
                    }

                    if ($winnerTeamId === ($leg['awayTeamId'] ?? null)) {
                        $winnerTeamName = $leg['awayTeam'] ?? null;
                        break;
                    }
                }

                return [
                    'legs' => $legs,
                    'winnerTeamId' => $winnerTeamId,
                    'winnerTeamName' => $winnerTeamName,
                    'aggregateAvailable' => ($latestLeg['homeAggregateScore'] ?? null) !== null
                        || ($latestLeg['awayAggregateScore'] ?? null) !== null,
                    'homeAggregateScore' => $latestLeg['homeAggregateScore'] ?? null,
                    'awayAggregateScore' => $latestLeg['awayAggregateScore'] ?? null,
                ];
            }, $round['ties']));
        }
        unset($round);

        return array_values($rounds);
    }

    public function getPrintData(string $leagueName, ?Carbon $now = null): array
    {
        $competition = $this->getCompetitionData();
        $now = ($now ?: now(self::TIMEZONE))->copy()->timezone(self::TIMEZONE);
        $resultsStart = $now->copy()->subDays(7);
        $fixturesEnd = $now->copy()->addDays(7);
        $matches = $competition['matches'] ?? [];

        $results = array_values(array_filter($matches, function (array $match) use ($resultsStart, $now) {
            return $match['isFinished']
                && $match['startsAt']
                && $match['startsAt']->betweenIncluded($resultsStart, $now);
        }));
        $fixtures = array_values(array_filter($matches, function (array $match) use ($now, $fixturesEnd) {
            return !$match['isFinished'] && ! in_array($match['status'] ?? '', ['inprogress', 'in_progress', 'live', 'abandoned', 'interrupted', 'postponed', 'cancelled', 'canceled'], true)
                && $match['startsAt']
                && $match['startsAt']->betweenIncluded($now, $fixturesEnd);
        }));

        $sortChronologically = function (array $a, array $b) {
            return $a['startsAt']->getTimestamp() <=> $b['startsAt']->getTimestamp();
        };
        usort($results, $sortChronologically);
        usort($fixtures, $sortChronologically);

        return array_merge($competition, [
            'leagueName' => $leagueName,
            'generatedAt' => $now,
            'resultsPeriod' => ['start' => $resultsStart, 'end' => $now->copy()],
            'fixturesPeriod' => ['start' => $now->copy(), 'end' => $fixturesEnd],
            'printLiveMatches' => $competition['liveMatches'] ?? [],
            'printOtherMatches' => $competition['otherMatches'] ?? [],
            'printResults' => $results,
            'printFixtures' => $fixtures,
        ]);
    }

    /**
     * Return one team's complete league season from the already normalised
     * competition data. Team IDs, never names, are used for matching.
     */
    public function getTeamSeasonData(int $teamId, string $leagueName): ?array
    {
        return $this->getTeamCompetitionData($teamId, $leagueName);
    }

    /**
     * Return a team's matches for one or more provider-defined phases. This is
     * shared by UEFA competitions, whose qualifying and league matches live in
     * the same SportsNext season.
     */
    public function getTeamPhaseData(int $teamId, string $leagueName, array $phases): ?array
    {
        return $this->getTeamCompetitionData($teamId, $leagueName, function (array $match) use ($phases) {
            return in_array($match['phaseType'] ?? null, $phases, true)
                || in_array($match['phase'] ?? null, $phases, true);
        });
    }

    private function getTeamCompetitionData(int $teamId, string $leagueName, ?callable $phaseFilter = null): ?array
    {
        $competition = $this->getCompetitionData();
        $team = $competition['teams'][$teamId] ?? null;

        if (!$team) {
            return null;
        }

        $matches = array_values(array_filter($competition['matches'], function (array $match) use ($teamId, $phaseFilter) {
            $isTeamMatch = $match['homeTeamId'] === $teamId || $match['awayTeamId'] === $teamId;

            return $isTeamMatch && (!$phaseFilter || $phaseFilter($match));
        }));

        usort($matches, function (array $a, array $b) {
            if (!$a['startsAt'] && !$b['startsAt']) {
                return 0;
            }

            if (!$a['startsAt']) {
                return 1;
            }

            if (!$b['startsAt']) {
                return -1;
            }

            return $a['startsAt']->getTimestamp() <=> $b['startsAt']->getTimestamp();
        });

        foreach ($matches as &$match) {
            $match['isHome'] = $match['homeTeamId'] === $teamId;
            $match['opponent'] = $match['isHome'] ? $match['awayTeam'] : $match['homeTeam'];
            $match['opponentEmblemUrl'] = $match['isHome']
                ? ($match['awayEmblemUrl'] ?? null)
                : ($match['homeEmblemUrl'] ?? null);
            $match['teamScore'] = $match['isHome'] ? $match['homeScore'] : $match['awayScore'];
            $match['opponentScore'] = $match['isHome'] ? $match['awayScore'] : $match['homeScore'];
        }
        unset($match);

        return array_merge($competition, [
            'leagueName' => $leagueName,
            'seasonName' => $competition['seasonName'] ?? null,
            'team' => $team,
            'teamMatches' => $matches,
            'seasonStats' => $this->teamSeasonStats($matches, $competition['standings'], $teamId),
        ]);
    }

    public function seasonId(): ?int
    {
        $seasonId = config($this->seasonConfigKey());
        if (! $seasonId) return null;
        return app(SportsNextSeasonSelectionService::class)->effectiveSeasonId($this->cachePrefix(), (int) $seasonId);
    }

    public function tournamentId(): ?int
    {
        $tournamentId = config($this->tournamentConfigKey());

        return $tournamentId ? (int) $tournamentId : null;
    }

    public function endpoints(): array
    {
        $seasonId = $this->seasonId();

        if (!$seasonId) {
            return [];
        }

        $endpoints = [
            'season_details' => $this->seasonDetailsUrl($seasonId),
            'schedule' => $this->seasonEndpointUrl($seasonId, 'schedule'),
            'standings' => $this->seasonEndpointUrl($seasonId, 'standings'),
        ];

        $tournamentId = $this->tournamentId();

        if ($tournamentId) {
            $endpoints['tournament_details'] = $this->tournamentUrl($tournamentId);
            $endpoints['tournament_seasons'] = $this->tournamentEndpointUrl($tournamentId, 'seasons');
        }

        return $endpoints;
    }

    public function normalizeCompetitionData(array $schedule, array $standings): array
    {
        $participants = $this->participantsFrom($schedule, $standings);
        $events = $this->eventsFrom($schedule);
        $matches = $this->normalizeMatches($events, $participants);

        $upcoming = array_values(array_filter($matches, function (array $match) {
            return !$match['isFinished'] && ! in_array($match['status'] ?? '', ['inprogress', 'in_progress', 'live', 'abandoned', 'interrupted', 'postponed', 'cancelled', 'canceled'], true) && (!$match['startsAt'] || $match['startsAt']->greaterThanOrEqualTo(now(self::TIMEZONE)->startOfDay()));
        }));

        $results = array_values(array_filter($matches, function (array $match) {
            return $match['isFinished'];
        }));

        usort($upcoming, function (array $a, array $b) {
            return strcmp((string) $a['sortDate'], (string) $b['sortDate']);
        });

        usort($results, function (array $a, array $b) {
            return strcmp((string) $b['sortDate'], (string) $a['sortDate']);
        });

        $standingsGroups = $this->normalizeStandingsGroups($standings, $participants);

        return [
            // Keep the established flat list for existing competition pages and
            // team statistics. Rows are grouped in source order, rather than
            // globally rank-sorted, so rank 1 from separate groups is not mixed.
            'standings' => $this->flattenStandingsGroups($standingsGroups),
            'standingsGroups' => $standingsGroups,
            'teams' => $this->normalizeTeams($participants),
            'matches' => $matches,
            'liveMatches' => array_values(array_filter($matches, fn ($match) => in_array($match['status'], ['inprogress', 'in_progress', 'live'], true))),
            'otherMatches' => array_values(array_filter($matches, fn ($match) => in_array($match['status'], ['abandoned', 'interrupted', 'postponed', 'cancelled', 'canceled'], true))),
            'upcomingFixtures' => array_slice($upcoming, 0, self::UPCOMING_LIMIT),
            'recentResults' => array_slice($results, 0, self::RESULTS_LIMIT),
            'lastUpdated' => $this->findLastUpdated($schedule, $standings),
            'seasonName' => $this->seasonName($schedule, $standings),
            'seasonId' => $this->seasonId(),
            'apiConfigured' => true,
            'apiError' => false,
            'usingStaleData' => false,
        ];
    }

    private function fetchSeasonEndpoint(int $seasonId, string $endpoint, bool $force = false): array
    {
        $cacheKey = sprintf('schibsted_sports.%s.%d.%s', $this->cachePrefix(), $seasonId, $endpoint);
        $ttl = (int) config('services.schibsted_sports.cache_ttl', 900);

        if (! $force && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);

            if (is_array($cached)) {
                return $cached;
            }
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout(3)
                ->timeout((int) config('services.schibsted_sports.timeout', 10))
                ->retry(
                    (int) config('services.schibsted_sports.retry_times', 1),
                    (int) config('services.schibsted_sports.retry_sleep', 250),
                    fn (Throwable $exception) => $exception instanceof ConnectionException
                        || ($exception instanceof RequestException && $exception->response?->serverError())
                )
                ->get($this->seasonEndpointUrl($seasonId, $endpoint))
                ->throw();
        } catch (ConnectionException $exception) {
            throw $exception;
        } catch (RequestException $exception) {
            throw $exception;
        }

        $data = $response->json();

        if (!is_array($data)) {
            throw new UnexpectedValueException('Schibsted Sports API returned invalid JSON.');
        }

        Cache::put($cacheKey, $data, now()->addSeconds($ttl));

        return $data;
    }

    private function seasonEndpointUrl(int $seasonId, string $endpoint): string
    {
        return sprintf('%s/%s', $this->seasonDetailsUrl($seasonId), ltrim($endpoint, '/'));
    }

    private function seasonDetailsUrl(int $seasonId): string
    {
        $baseUrl = rtrim(config('services.schibsted_sports.base_url'), '/');

        return sprintf('%s/tournaments/seasons/%d', $baseUrl, $seasonId);
    }

    private function tournamentUrl(int $tournamentId): string
    {
        $baseUrl = rtrim(config('services.schibsted_sports.base_url'), '/');

        return sprintf('%s/tournaments/%d', $baseUrl, $tournamentId);
    }

    private function tournamentEndpointUrl(int $tournamentId, string $endpoint): string
    {
        return sprintf('%s/%s', $this->tournamentUrl($tournamentId), ltrim($endpoint, '/'));
    }

    private function normalizeStandingsGroups(array $standings, array $participants): array
    {
        $groups = $standings['standings'] ?? [];
        $normalizedGroups = [];

        foreach ($groups as $group) {
            $rows = [];

            foreach (($group['teamStandings'] ?? []) as $teamStanding) {
                $teamId = $teamStanding['teamId'] ?? null;
                $participant = $teamId && isset($participants[$teamId]) ? $participants[$teamId] : [];
                $goalsFor = $this->nullableInt($teamStanding['goalsFor'] ?? null);
                $goalsAgainst = $this->nullableInt($teamStanding['goalsAgainst'] ?? null);

                $rows[] = [
                    'rank' => $this->nullableInt($teamStanding['rank'] ?? null),
                    'teamId' => $teamId,
                    'teamName' => $participant['name'] ?? $teamStanding['teamName'] ?? 'Ukjent lag',
                    'shortName' => $participant['shortName'] ?? $participant['abbreviation'] ?? null,
                    'emblemUrl' => $this->extractImageUrl($participant),
                    'emblemType' => $this->participantVisualType($participant),
                    'played' => $this->nullableInt($teamStanding['played'] ?? null),
                    'wins' => $this->nullableInt($teamStanding['wins'] ?? null),
                    'draws' => $this->nullableInt($teamStanding['draws'] ?? null),
                    'losses' => $this->nullableInt($teamStanding['losses'] ?? null),
                    'goalsFor' => $goalsFor,
                    'goalsAgainst' => $goalsAgainst,
                    'goalDifference' => $this->goalDifference($teamStanding, $goalsFor, $goalsAgainst),
                    'points' => $this->nullableInt($teamStanding['points'] ?? null),
                    'groupName' => $group['groupName'] ?? null,
                    'stageName' => $group['stageName'] ?? null,
                    'rule' => is_array($teamStanding['rule'] ?? null) ? $teamStanding['rule'] : null,
                ];
            }

            usort($rows, function (array $a, array $b) {
                return ($a['rank'] ?? 999) <=> ($b['rank'] ?? 999);
            });

            $normalizedGroups[] = [
                'groupName' => $group['groupName'] ?? null,
                'stageName' => $group['stageName'] ?? null,
                'specialNotes' => $group['specialNotes'] ?? [],
                'rows' => $rows,
            ];
        }

        return $normalizedGroups;
    }

    private function flattenStandingsGroups(array $groups): array
    {
        $rows = [];

        foreach ($groups as $group) {
            foreach ($group['rows'] as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function normalizeMatches(array $events, array $participants): array
    {
        $matches = [];

        foreach ($events as $event) {
            $homeId = $event['participantIds'][0] ?? null;
            $awayId = $event['participantIds'][1] ?? null;
            $startsAt = $this->parseDate($event['startDate'] ?? null);
            $statusType = strtolower((string) ($event['status']['type'] ?? ''));
            $statusSubtype = strtolower((string) ($event['status']['subtype'] ?? ''));
            $isFinished = $this->isFinishedStatus($statusType, $statusSubtype);

            $matches[] = [
                'id' => $event['id'] ?? null,
                'startsAt' => $startsAt,
                'sortDate' => $startsAt ? $startsAt->toIso8601String() : '',
                'dateKey' => $startsAt ? $startsAt->format('Y-m-d') : 'ukjent',
                'dateLabel' => $startsAt ? $startsAt->format('d.m.Y') : 'Dato ikke satt',
                'timeLabel' => $startsAt ? $startsAt->format('H:i') : '',
                'homeTeamId' => $this->nullableInt($homeId),
                'awayTeamId' => $this->nullableInt($awayId),
                'homeTeam' => $this->teamName($participants, $homeId),
                'awayTeam' => $this->teamName($participants, $awayId),
                'homeEmblemUrl' => $this->teamEmblem($participants, $homeId),
                'awayEmblemUrl' => $this->teamEmblem($participants, $awayId),
                'homeEmblemType' => $this->teamEmblemType($participants, $homeId),
                'awayEmblemType' => $this->teamEmblemType($participants, $awayId),
                'homeScore' => ($isFinished || in_array($statusType, ['inprogress', 'in_progress', 'live'], true)) ? $this->scoreFor($event, $homeId) : null,
                'awayScore' => ($isFinished || in_array($statusType, ['inprogress', 'in_progress', 'live'], true)) ? $this->scoreFor($event, $awayId) : null,
                'homeAggregateScore' => $this->resultValue($event, $homeId, 'aggregateScore'),
                'awayAggregateScore' => $this->resultValue($event, $awayId, 'aggregateScore'),
                'homeOvertimeScore' => $this->resultValue($event, $homeId, 'overtimeScore'),
                'awayOvertimeScore' => $this->resultValue($event, $awayId, 'overtimeScore'),
                'homePenaltyScore' => $this->penaltyScoreFor($event, $homeId),
                'awayPenaltyScore' => $this->penaltyScoreFor($event, $awayId),
                'winnerTeamId' => $this->nullableInt($event['winners']['winnerId'] ?? null),
                'status' => $statusType,
                'statusSubtype' => $statusSubtype,
                'statusLabel' => $this->statusLabel($statusType, $statusSubtype),
                'isFinished' => $isFinished,
                'round' => $this->roundLabel($event),
                'phaseType' => $event['tournament']['phaseType'] ?? $event['phaseType'] ?? null,
                'phase' => $event['tournament']['phase'] ?? $event['phase'] ?? null,
                'stage' => $event['tournament']['stage'] ?? $event['stage'] ?? null,
                'stageName' => $event['tournament']['stageName'] ?? $event['stageName'] ?? null,
                'roundNumber' => $this->nullableInt($event['tournament']['round'] ?? $event['round'] ?? null),
            ];
        }

        return $matches;
    }

    private function normalizeTeams(array $participants): array
    {
        $teams = [];

        foreach ($participants as $teamId => $participant) {
            if (!is_array($participant) || !is_numeric($teamId)) {
                continue;
            }

            $teams[(int) $teamId] = [
                'teamId' => (int) $teamId,
                'teamName' => $participant['name'] ?? 'Ukjent lag',
                'shortName' => $participant['shortName'] ?? $participant['abbreviation'] ?? null,
                'emblemUrl' => $this->extractImageUrl($participant),
                'emblemType' => $this->participantVisualType($participant),
            ];
        }

        return $teams;
    }

    /**
     * Build team-page season statistics from the existing normalised league
     * schedule. Only completed matches with both final scores are included.
     */
    private function teamSeasonStats(array $matches, array $standings, int $teamId): array
    {
        $standing = null;

        foreach ($standings as $row) {
            if ($this->nullableInt($row['teamId'] ?? null) === $teamId) {
                $standing = $row;
                break;
            }
        }

        $finishedMatches = array_values(array_filter($matches, function (array $match) {
            return $match['isFinished']
                && $match['teamScore'] !== null
                && $match['opponentScore'] !== null;
        }));

        $home = ['wins' => 0, 'draws' => 0, 'losses' => 0];
        $away = ['wins' => 0, 'draws' => 0, 'losses' => 0];
        $form = [];
        $largestWin = null;
        $largestLoss = null;
        $highestScoringMatch = null;
        $cleanSheets = 0;

        foreach ($finishedMatches as $match) {
            $teamScore = $match['teamScore'];
            $opponentScore = $match['opponentScore'];
            $result = $teamScore > $opponentScore ? 'V' : ($teamScore === $opponentScore ? 'U' : 'T');

            if ($result === 'V') {
                if ($match['isHome']) {
                    $home['wins']++;
                } else {
                    $away['wins']++;
                }
            } elseif ($result === 'U') {
                if ($match['isHome']) {
                    $home['draws']++;
                } else {
                    $away['draws']++;
                }
            } else {
                if ($match['isHome']) {
                    $home['losses']++;
                } else {
                    $away['losses']++;
                }
            }

            if ($opponentScore === 0) {
                $cleanSheets++;
            }

            $form[] = ['result' => $result];
            $record = [
                'opponent' => $match['opponent'],
                'teamScore' => $teamScore,
                'opponentScore' => $opponentScore,
                'isHome' => $match['isHome'],
                'startsAt' => $match['startsAt'],
            ];
            $margin = $teamScore - $opponentScore;
            $totalGoals = $teamScore + $opponentScore;

            if ($margin > 0 && ($largestWin === null || $margin > $largestWin['margin'])) {
                $largestWin = $record + ['margin' => $margin];
            }

            if ($margin < 0 && ($largestLoss === null || $margin < $largestLoss['margin'])) {
                $largestLoss = $record + ['margin' => $margin];
            }

            if ($highestScoringMatch === null || $totalGoals > $highestScoringMatch['totalGoals']) {
                $highestScoringMatch = $record + ['totalGoals' => $totalGoals];
            }
        }

        return [
            'hasFinishedMatches' => count($finishedMatches) > 0,
            'keyFigures' => [
                ['label' => 'Tabellplass', 'value' => $standing['rank'] ?? null],
                ['label' => 'Kamper spilt', 'value' => $standing['played'] ?? null],
                ['label' => 'Seire', 'value' => $standing['wins'] ?? null],
                ['label' => 'Uavgjort', 'value' => $standing['draws'] ?? null],
                ['label' => 'Tap', 'value' => $standing['losses'] ?? null],
                ['label' => 'Mål for', 'value' => $standing['goalsFor'] ?? null],
                ['label' => 'Mål mot', 'value' => $standing['goalsAgainst'] ?? null],
                ['label' => 'Målforskjell', 'value' => $standing['goalDifference'] ?? null],
                ['label' => 'Poeng', 'value' => $standing['points'] ?? null],
            ],
            'form' => array_slice($form, -5),
            'home' => $home,
            'away' => $away,
            'records' => [
                'largestWin' => $largestWin,
                'largestLoss' => $largestLoss,
                'highestScoringMatch' => $highestScoringMatch,
                'cleanSheets' => $cleanSheets,
            ],
        ];
    }

    private function seasonName(array ...$responses): ?string
    {
        foreach ($responses as $response) {
            $name = $response['tournamentSeason']['name'] ?? null;

            if (is_string($name) && trim($name) !== '') {
                return $name;
            }
        }

        return null;
    }

    private function participantsFrom(array $schedule, array $standings): array
    {
        return ($schedule['participants'] ?? []) + ($standings['participants'] ?? []);
    }

    private function eventsFrom(array $schedule): array
    {
        return is_array($schedule['events'] ?? null) ? $schedule['events'] : [];
    }

    private function scoreFor(array $event, $participantId): ?int
    {
        if (!$participantId) {
            return null;
        }

        return $this->nullableInt($event['results'][$participantId]['runningScore'] ?? null);
    }

    private function resultValue(array $event, $participantId, string $field): ?int
    {
        if (!$participantId) {
            return null;
        }

        return $this->nullableInt($event['results'][$participantId][$field] ?? null);
    }

    private function penaltyScoreFor(array $event, $participantId): ?int
    {
        foreach (['penaltyScore', 'penaltyShootoutScore', 'shootoutScore'] as $field) {
            $score = $this->resultValue($event, $participantId, $field);

            if ($score !== null) {
                return $score;
            }
        }

        return null;
    }

    private function isKnockoutMatch(array $match): bool
    {
        if (($match['phaseType'] ?? null) !== 'cup') {
            return false;
        }

        return ($match['phase'] ?? null) !== 'qualification'
            && ($match['stage'] ?? null) !== 'cupQualificationRound';
    }

    private function isFinishedStatus(string $statusType, string $statusSubtype): bool
    {
        return in_array($statusType, ['finished', 'done', 'ended'], true)
            || in_array($statusSubtype, ['finished', 'fulltime', 'full_time', 'ft'], true);
    }

    private function statusLabel(string $statusType, string $statusSubtype): string
    {
        $status = in_array($statusType, ['inprogress', 'in_progress', 'live', 'abandoned', 'interrupted', 'postponed', 'cancelled', 'canceled'], true) ? $statusType : ($statusSubtype ?: $statusType);

        $labels = [
            'finished' => 'Ferdig',
            'done' => 'Ferdig',
            'ended' => 'Ferdig',
            'postponed' => 'Utsatt',
            'cancelled' => 'Avlyst',
            'canceled' => 'Avlyst',
            'delayed' => 'Forsinket',
            'interrupted' => 'Avbrutt',
            'abandoned' => 'Avbrutt',
            'live' => 'Pågår',
            'inprogress' => 'Pågår',
            'in_progress' => 'Pågår',
            'notstarted' => 'Ikke startet',
            'not_started' => 'Ikke startet',
            'scheduled' => 'Ikke startet',
            'fixture' => 'Ikke startet',
        ];

        return $labels[$status] ?? ($status ? ucfirst($status) : 'Ikke startet');
    }

    private function roundLabel(array $event): ?string
    {
        foreach (['roundName', 'stageName', 'stage', 'groupName', 'name'] as $key) {
            $value = $event['tournament'][$key] ?? $event[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }

    private function teamName(array $participants, $teamId): string
    {
        if (!$teamId || !isset($participants[$teamId])) {
            return 'Ukjent lag';
        }

        return $participants[$teamId]['name'] ?? 'Ukjent lag';
    }

    private function teamEmblem(array $participants, $teamId): ?string
    {
        if (!$teamId || !isset($participants[$teamId])) {
            return null;
        }

        return $this->extractImageUrl($participants[$teamId]);
    }

    private function teamEmblemType(array $participants, $teamId): ?string
    {
        if (!$teamId || !isset($participants[$teamId])) {
            return null;
        }

        return $this->participantVisualType($participants[$teamId]);
    }

    private function extractImageUrl(array $participant): ?string
    {
        // National teams have both a federation crest and an actual flag. The
        // football pages deliberately use the flag; clubs use their crest.
        if ($this->participantVisualType($participant) === 'flag') {
            $flagUrl = $participant['images']['countryFlag']['url'] ?? null;

            return is_string($flagUrl) && filter_var($flagUrl, FILTER_VALIDATE_URL)
                ? $this->sportsNextImageVariantUrl($flagUrl, 64)
                : null;
        }

        // VG Live turns a club-logo resource URL into a clipped image variant.
        // The bare resource URL is not directly renderable as an image.
        $clubLogoUrl = $participant['images']['clubLogo']['url'] ?? null;

        if (is_string($clubLogoUrl) && filter_var($clubLogoUrl, FILTER_VALIDATE_URL)) {
            return $this->sportsNextImageVariantUrl($clubLogoUrl, 64);
        }

        foreach ($participant as $key => $value) {
            if (is_array($value)) {
                $nested = $this->extractImageUrl($value);

                if ($nested) {
                    return $nested;
                }

                continue;
            }

            if (!is_string($value) || !preg_match('/^https?:\/\//', $value)) {
                continue;
            }

            if (preg_match('/(logo|crest|emblem|badge|image|picture)/i', (string) $key)) {
                return $value;
            }
        }

        return null;
    }

    private function participantVisualType(array $participant): ?string
    {
        if (($participant['type'] ?? null) !== 'team') {
            return null;
        }

        return ($participant['subtype'] ?? null) === 'national' ? 'flag' : 'crest';
    }

    private function sportsNextImageVariantUrl(string $url, int $size): string
    {
        $separator = str_contains($url, '?') ? '&' : '?';

        return $url.$separator.'rule=clip-'.$size.'x'.$size;
    }

    private function goalDifference(array $teamStanding, ?int $goalsFor, ?int $goalsAgainst): ?int
    {
        foreach (['goalDifference', 'goalsDifference', 'goaldifference'] as $key) {
            if (array_key_exists($key, $teamStanding)) {
                return $this->nullableInt($teamStanding[$key]);
            }
        }

        if ($goalsFor === null || $goalsAgainst === null) {
            return null;
        }

        return $goalsFor - $goalsAgainst;
    }

    private function findLastUpdated(array ...$responses): ?Carbon
    {
        foreach ($responses as $response) {
            $date = $this->findDateByKey($response, ['lastUpdated', 'updatedAt', 'generatedAt', 'updated']);

            if ($date) {
                return $date;
            }
        }

        return null;
    }

    private function findDateByKey(array $data, array $keys): ?Carbon
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $nested = $this->findDateByKey($value, $keys);

                if ($nested) {
                    return $nested;
                }

                continue;
            }

            if (in_array((string) $key, $keys, true)) {
                return $this->parseDate($value);
            }
        }

        return null;
    }

    private function parseDate($value): ?Carbon
    {
        if (!$value) {
            return null;
        }

        try {
            return Carbon::parse($value)->timezone(self::TIMEZONE);
        } catch (Throwable $exception) {
            return null;
        }
    }

    private function nullableInt($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function emptyCompetitionData(bool $apiError, bool $usingStaleData): array
    {
        return [
            'standings' => [],
            'teams' => [],
            'matches' => [],
            'liveMatches' => [],
            'otherMatches' => [],
            'upcomingFixtures' => [],
            'recentResults' => [],
            'lastUpdated' => null,
            'seasonName' => null,
            'seasonId' => $this->seasonId(),
            'seasonName' => null,
            'apiConfigured' => (bool) $this->seasonId(),
            'apiError' => $apiError,
            'usingStaleData' => $usingStaleData,
        ];
    }

    private function lastGoodCacheKey(int $seasonId): string
    {
        return 'schibsted_sports.'.$this->cachePrefix().'.'.$seasonId.'.last_good';
    }

    private function logApiFailure(Throwable $exception): void
    {
        $context = [
            'operation' => $this->cachePrefix(),
            'failure_kind' => match (true) {
                $exception instanceof ConnectionException => 'connection_failure',
                $exception instanceof RequestException => 'http_status',
                $exception instanceof UnexpectedValueException => 'invalid_payload',
                default => 'unexpected_error',
            },
        ];
        if ($exception instanceof RequestException && $exception->response !== null) {
            $context['status'] = $exception->response->status();
        }

        ($this->notifier ?? app(ExternalDataFailureNotifier::class))->report(
            'sportsnext-competition',
            'SportsNext-data for '.$this->competitionLogName().' kunne ikke hentes.',
            $context
        );
    }

    abstract protected function tournamentConfigKey(): string;

    abstract protected function seasonConfigKey(): string;

    abstract protected function cachePrefix(): string;

    abstract protected function competitionLogName(): string;
}
