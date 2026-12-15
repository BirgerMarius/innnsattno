<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

class TvGuideService
{
    private const ENDPOINT = 'https://tvguide.vg.no/backend/api/tv-schedule';
    private const FRESH_TTL_SECONDS = 3900;
    private const TIMEZONE = 'Europe/Oslo';
    private const UPCOMING_DAYS = 7;

    /**
     * Exact VG titles are intentional: slugs are not reliable for UEFA programming.
     * A fixture-shaped sportsEvent.name is still required before an item is shown.
     */
    private const FOOTBALL_COMPETITIONS = [
        'premier-league' => ['label' => 'Premier League', 'title' => 'Premier League'],
        'eliteserien' => ['label' => 'Eliteserien', 'title' => 'Eliteserien'],
        'obos-ligaen' => ['label' => 'OBOS-ligaen', 'title' => 'OBOS-ligaen'],
        'la-liga' => ['label' => 'La Liga', 'title' => 'LaLiga EA Sports'],
        'bundesliga' => ['label' => 'Bundesliga', 'title' => 'Bundesliga'],
        'champions-league' => ['label' => 'Champions League', 'title' => 'UEFA Champions League'],
        'europa-league' => ['label' => 'Europa League', 'title' => 'UEFA Europa League'],
        'conference-league' => ['label' => 'Conference League', 'title' => 'UEFA Conference League'],
        'nations-league' => ['label' => 'Nations League', 'title' => 'UEFA Nations League', 'allow_scheduled' => true, 'calendar_week' => true],
        'carabao-cup' => ['label' => 'Carabao Cup', 'title' => 'Carabao Cup'],
    ];

    /**
     * Competitions that have their own printable football page, plus the three
     * large European leagues which VG exposes in the same schedule feed.  The
     * titles are deliberately explicit: this keeps handball and studio shows
     * out even when their event name happens to look like a fixture.
     */
    private const WEEKLY_FOOTBALL_TITLES = [
        'Premier League' => 'Premier League',
        'Eliteserien' => 'Eliteserien',
        'UEFA Champions League' => 'Champions League',
        'UEFA Europa League' => 'Europa League',
        'UEFA Conference League' => 'Conference League',
        'UEFA Nations League' => 'Nations League',
        'FIFA World Cup' => 'Fotball-VM',
        'FIFA World Cup 2026' => 'Fotball-VM',
        'Fotball-VM' => 'Fotball-VM',
        'La Liga' => 'La Liga',
        'LaLiga' => 'La Liga',
        'LaLiga EA Sports' => 'La Liga',
        'Bundesliga' => 'Bundesliga',
        'Serie A' => 'Serie A',
        'Serie A Enilive' => 'Serie A',
        'OBOS-ligaen' => 'OBOS-ligaen',
        'Carabao Cup' => 'Carabao Cup',
        'EFL Cup' => 'Carabao Cup',
        'English League Cup' => 'Carabao Cup',
        'Den engelske ligacupen' => 'Carabao Cup',
    ];

    /**
     * VG changes presentation titles more often than stable title IDs/slugs.
     * Keep verified aliases here so sport programmes cannot enter solely due to
     * a dash in a name. IDs and slugs are used before human-readable aliases.
     */
    private const WEEKLY_FOOTBALL_IDENTIFIERS = [
        667060 => 'Eliteserien', // Eliteserien
        246959 => 'Champions League', // UEFA Champions League
        572756 => 'Nations League', // UEFA Nations League
        36804 => 'La Liga', // LaLiga EA Sports
        78710 => 'OBOS-ligaen',
        668402 => 'Carabao Cup', // VG Carabao Cup, verified 2026-12-15
    ];

    private const WEEKLY_FOOTBALL_SLUGS = [
        'la-liga' => 'La Liga',
        'obos-ligaen-1' => 'OBOS-ligaen',
        'carabao-cup' => 'Carabao Cup',
    ];

    /**
     * Only add entries after verifying their exact VG representation.  This is
     * deliberately separate from the competition boxes above: a Norway match
     * is highlighted in the ordinary prison TV guide, not shown in a new box.
     */
    private const SUPPORTED_NORWAY_MENS_COMPETITIONS = [
        [
            'title_id' => 572756,
            'title_type' => 'sportsTitle',
            'title' => 'UEFA Nations League',
            'slug' => 'uefa-nations-league',
        ],
    ];

    public function __construct(private ExternalDataFailureNotifier $failureNotifier)
    {
    }

    public function getSchedule(CarbonInterface $date, array $channels, string $operation): array
    {
        $date = $date->copy()->setTimezone(self::TIMEZONE);
        $keys = $this->cacheKeys($date, $channels, $this->cacheSelection($channels, $operation));
        $schedule = Cache::get($keys['fresh'], Cache::get($keys['stale']));
        return is_array($schedule) ? $schedule : [];
    }

    public function lastUpdated(CarbonInterface $date, array $channels, ?string $selection = null): ?\Carbon\Carbon
    {
        $value = Cache::get($this->cacheKeys($date, $channels, $this->cacheSelection($channels, $selection))['updated']);
        return is_string($value) ? \Carbon\Carbon::parse($value)->setTimezone(self::TIMEZONE) : null;
    }

    public function refreshDeferred(CarbonInterface $date, array $channels, ?string $selection = null): bool
    {
        $date = $date->copy()->setTimezone(self::TIMEZONE);
        return Cache::has($this->cacheKeys($date, $channels, $this->cacheSelection($channels, $selection))['updated'].'.unpublished');
    }

    /** True when the page can read a date-specific local schedule without fetching. */
    public function hasCachedSchedule(CarbonInterface $date, array $channels, ?string $selection = null): bool
    {
        $date = $date->copy()->setTimezone(self::TIMEZONE);
        $keys = $this->cacheKeys($date, $channels, $this->cacheSelection($channels, $selection));

        return is_array(Cache::get($keys['fresh'])) || is_array(Cache::get($keys['stale']));
    }

    /** A scheduled source check; the same lock protects all users of this data key. */
    public function refreshSchedule(CarbonInterface $date, array $channels, string $selection): bool
    {
        $date = $date->copy()->setTimezone(self::TIMEZONE)->startOfDay();
        $keys = $this->cacheKeys($date, $channels, $selection);
        $key = $selection.'-'.$date->format('Y-m-d');
        $lock = Cache::lock('fetch.'.$keys['stale'], 45);
        if (! $lock->get()) {
            return false;
        }
        try {
            $existing = Cache::get($keys['stale']);
            $essential = $date->isSameDay(now(self::TIMEZONE));
            try {
                $schedule = $this->fetch($date, $channels);
                // VG returns [] for dates not yet published. A missing current day is not usable.
                if ($schedule === [] && ! $essential) {
                    // VG uses an empty root response outside its publication window.
                    // It is not a channel-level source failure and must neither overwrite
                    // same-date data nor be reported as a complete, usable refresh.
                    Cache::put($keys['updated'].'.unpublished', true, now()->addMinutes(15));
                    if (is_array($existing) && $existing !== []) {
                        return true;
                    }
                    app(ExternalDataMonitor::class)->checked('tv-guide-vg', $key, 'tv', $selection.' – '.$date->format('Y-m-d').' (TV og fotball)', false, true, false, null, $date->copy()->endOfDay()->setTimezone(config('app.timezone')));

                    return true;
                }
                Cache::forget($keys['updated'].'.unpublished');
                [$schedule, $coverage] = $this->reconcileChannelCoverage($date, $schedule, $existing, $channels);
                $schedule = $this->supplementFootballIdentities($date, $schedule);
                $this->storeSchedule($keys, $schedule, $coverage['complete']);
                $this->recordChannelHealth($date, $selection, $channels, $coverage);

                if (! $coverage['complete']) {
                    $summary = 'VG TV-guide mangler programdata for: '.implode(', ', $coverage['missing']).'.';
                    $this->failureNotifier->report('tv-guide-vg', $summary, [
                        'operation' => $key, 'date' => $date->format('Y-m-d'), 'failure_kind' => 'partial-coverage',
                    ]);
                    app(ExternalDataMonitor::class)->checked('tv-guide-vg', $key, 'tv', $selection.' – '.$date->format('Y-m-d').' (TV og fotball)', $essential, false, $this->scheduleHasListings($schedule), $summary, $date->copy()->endOfDay()->setTimezone(config('app.timezone')));

                    return true;
                }

                $this->failureNotifier->reportSuccess('tv-guide-vg', $key);
                app(ExternalDataMonitor::class)->checked('tv-guide-vg', $key, 'tv', $selection.' – '.$date->format('Y-m-d').' (TV og fotball)', $essential, true, true, null, $date->copy()->endOfDay()->setTimezone(config('app.timezone')));
                return true;
            } catch (Throwable $exception) {
                $this->failureNotifier->report('tv-guide-vg', $this->summary($exception), [
                    'operation' => $key, 'date' => $date->format('Y-m-d'),
                    'failure_kind' => $this->failureKind($exception),
                    'status' => $exception instanceof RequestException ? $exception->response?->status() : null,
                ]);
                // A transport failure has no VG rows to reconcile, but each
                // requested channel still needs its own availability decision.
                // This lets a Strim/local fallback suppress only its own alert;
                // another channel with no data remains visible to the monitor.
                [, $coverage] = $this->reconcileChannelCoverage($date, [], $existing, $channels);
                $this->recordChannelHealth($date, $selection, $channels, $coverage);
                app(ExternalDataMonitor::class)->checked('tv-guide-vg', $key, 'tv', $selection.' – '.$date->format('Y-m-d').' (TV og fotball)', $essential, false, is_array($existing) && $existing !== [], $this->summary($exception), $date->copy()->endOfDay()->setTimezone(config('app.timezone')));
                return false;
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Add a presentation-safe title without changing the cached VG payload.
     */
    public function withDisplayTitles(array $schedule): array
    {
        foreach ($schedule as &$channel) {
            if (!is_array($channel) || !is_array($channel['listings'] ?? null)) {
                continue;
            }

            foreach ($channel['listings'] as &$listing) {
                if (is_array($listing)) {
                    $listing['displayTitle'] = $this->displayTitle($listing);
                    $listing['norwayMensMatchLabel'] = $this->norwayMensMatchLabel($listing);
                    $listing['highlightLivePremierLeague'] = $this->weeklyFootballCompetition($listing) === 'Premier League'
                        && $this->broadcastType($listing) === 'Vises direkte'
                        && $this->isWeeklyFootballFixture($listing);
                }
            }
            unset($listing);
        }
        unset($channel);

        return $schedule;
    }

    public function displayTitle(array $listing): string
    {
        $title = trim((string) data_get($listing, 'title.title', ''));
        $eventName = $this->footballEventName($listing);

        if ($title === '' || $eventName === '' || $this->titleAlreadyContainsEvent($title, $eventName)) {
            return $title;
        }

        // VG may put a programme category in title and the fuller category plus
        // season in sportsEvent.name ("...: Magasin" + "Magasin 2026/27").
        if (preg_match('/^(.+?):\s*(.+)$/u', $title, $parts) === 1
            && Str::startsWith(Str::lower($this->formatEventName($eventName)), Str::lower(trim($parts[2])).' ')) {
            return trim($parts[1]).': '.$this->formatEventName($eventName);
        }

        return $title.': '.$this->formatEventName($eventName);
    }

    /**
     * A label for a verified Norway men's fixture, or null for all other
     * programmes.  Do not require isLive: VG has marked a scheduled first
     * broadcast as false before kick-off.  Replays remain excluded.
     */
    public function norwayMensMatchLabel(array $listing): ?string
    {
        if (($listing['isRerun'] ?? false) === true || ! $this->hasSupportedNorwayMensCompetition($listing)) {
            return null;
        }

        $participants = $this->fixtureParticipants((string) data_get($listing, 'sportsEvent.name', ''));

        if ($participants === null || ! in_array('Norge', $participants, true)) {
            return null;
        }

        return '⚽ '.implode(' – ', $participants);
    }

    public static function ringerikeChannels(): array
    {
        return self::channelsForPrison('ringerike');
    }

    /** The existing Ilseng selection used by its TV guide printout. */
    public static function ilsengChannels(): array
    {
        return self::channelsForPrison('ilseng');
    }

    public static function channelsForPrison(string $prison): array
    {
        $definition = config("prisons.all.{$prison}");
        if (! is_array($definition)) throw new UnexpectedValueException('Ukjent fengsel for TV-guiden.');

        return array_values($definition['tv_channels'] ?? []);
    }

    /** @return array<string, array<int, string>> Active TV selections per prison. */
    public static function prisonChannelSelections(): array
    {
        $selections = [];

        foreach (config('prisons.all', []) as $slug => $definition) {
            $channels = is_array($definition) ? array_values($definition['tv_channels'] ?? []) : [];
            if (($definition['features']['tv'] ?? false) && $channels !== []) {
                $selections[$slug] = $channels;
            }
        }

        return $selections;
    }

    /**
     * Return direct, identifiable football matches for one supported competition.
     * The cache is shared between all football pages and printouts. Nations
     * League callers can opt into an exact rolling seven-day period; its
     * default remains the calendar week for the existing team-page use.
     */
    public function getUpcomingCompetitionMatches(CarbonInterface $now, string $competition, string $operation, int $limit, bool $useRollingSevenDayPeriod = false, string $prison = 'ringerike'): array
    {
        if (!isset(self::FOOTBALL_COMPETITIONS[$competition])) {
            throw new UnexpectedValueException('Ukjent fotballturnering for TV-oversikten.');
        }

        $definition = self::FOOTBALL_COMPETITIONS[$competition];
        $now = $now->copy()->setTimezone(self::TIMEZONE);
        [$periodStart, $end] = $this->competitionTvPeriod($now);
        $dates = collect(range(0, $periodStart->diffInDays($end)))
            ->map(fn (int $offset) => $periodStart->copy()->addDays($offset)->startOfDay())
            ->all();
        $channels = self::channelsForPrison($prison);
        if ($channels === []) return ['competitionLabel' => $definition['label'], 'channelSelection' => 'Kongsvinger fengsel – under klargjøring', 'matches' => [], 'hasSourceFailure' => false, 'usingStaleData' => false, 'missingMatchNames' => 0, 'excludedNonMatchProgrammes' => 0, 'periodStart' => $periodStart, 'periodEnd' => $end, 'missingLocalDataDates' => [], 'unpublishedDates' => [], 'hasIncompleteProgramData' => false, 'tvPending' => true];
        $schedules = [];
        $missingLocalDataDates = [];
        $unpublishedDates = [];
        $hasIncompleteProgramData = false;
        $usingStaleData = false;

        foreach ($dates as $date) {
            $keys = $this->cacheKeys($date, $channels, $prison);
            $fresh = Cache::get($keys['fresh']);
            if (is_array($fresh)) {
                if ($fresh === []) {
                    $unpublishedDates[] = $date;
                }
                $schedules[] = $fresh;
                continue;
            }
            $stale = Cache::get($keys['stale']);
            if (is_array($stale)) {
                if ($stale === []) {
                    $unpublishedDates[] = $date;
                }
                $schedules[] = $stale;
                $usingStaleData = true;
            } else {
                if (Cache::has($keys['updated'].'.unpublished')) {
                    $unpublishedDates[] = $date;
                } else {
                    $missingLocalDataDates[] = $date;
                }
            }
        }

        $matches = [];
        $unresolved = [];
        $excludedNonMatchProgrammes = 0;
        foreach ($schedules as $schedule) {
            foreach ($schedule as $channel) {
                $slug = data_get($channel, 'channel.slug');
                if (is_string($slug) && $slug !== '' && ! in_array($slug, $channels, true)) continue;
                foreach (($channel['listings'] ?? []) as $listing) {
                    if (!$this->isCompetitionBroadcast($listing, $definition)) {
                        continue;
                    }
                    $startsAt = data_get($listing, 'startsAt');
                    if (!is_string($startsAt) || $startsAt === '') {
                        continue;
                    }
                    $startsAt = \Carbon\Carbon::parse($startsAt)->setTimezone(self::TIMEZONE);
                    if ($startsAt->lessThan($periodStart) || $startsAt->greaterThan($end)) {
                        continue;
                    }
                    if ($this->listingTextContains($listing, '/\b(studio|magasin|høydepunkter|highlights|oppsummering|sammendrag)\b/ui')) {
                        $excludedNonMatchProgrammes++;
                        continue;
                    }
                    $eventName = $this->footballEventName($listing);
                    if ($eventName === '') {
                        if ($this->broadcastType($listing) === 'Vises direkte') {
                            $key = (string) data_get($listing, 'id', $startsAt->toIso8601String().'|'.data_get($channel, 'channel.slug', data_get($channel, 'channel.name')));
                            $unresolved[$key] = ['startsAt' => $startsAt, 'channel' => trim((string) data_get($channel, 'channel.name', 'TV-kanal'))];
                        }
                        continue;
                    }
                    if (!$this->looksLikeFixtureName($eventName)) {
                        $excludedNonMatchProgrammes++;
                        continue;
                    }
                    $matches[$this->weeklyMatchKey($listing, (string) data_get($channel, 'channel.slug', data_get($channel, 'channel.name', '')), $startsAt)] = [
                        'name' => $this->formatEventName($eventName),
                        'startsAt' => $startsAt,
                        'channel' => trim((string) data_get($channel, 'channel.name', 'TV-kanal')),
                        'competition' => $definition['label'],
                        'broadcastType' => $this->broadcastType($listing),
                        'sourceBroadcastType' => $this->broadcastType($listing),
                    ];
                    $hasIncompleteProgramData = $hasIncompleteProgramData || (($channel['programDataStatus'] ?? null) === 'missing');
                }
            }
        }
        usort($matches, fn (array $left, array $right) => $left['startsAt']->getTimestamp() <=> $right['startsAt']->getTimestamp());

        return [
            'competitionLabel' => $definition['label'],
            'matches' => $this->withSportsNextMatchStatus(array_values($matches)),
            'channelSelection' => config("prisons.all.{$prison}.name", 'Ukjent fengsel'),
            'hasSourceFailure' => $missingLocalDataDates !== [],
            'usingStaleData' => $usingStaleData,
            'missingMatchNames' => count($unresolved),
            'unresolved' => array_values($unresolved),
            'excludedNonMatchProgrammes' => $excludedNonMatchProgrammes,
            'periodStart' => $periodStart,
            'periodEnd' => $end,
            'missingLocalDataDates' => $missingLocalDataDates,
            'unpublishedDates' => $unpublishedDates,
            'hasIncompleteProgramData' => $hasIncompleteProgramData,
        ];
    }

    /** Backwards-compatible entry point used by the existing Premier League pages. */
    public function getUpcomingPremierLeagueOnTv3Plus(CarbonInterface $now, string $operation, int $limit, bool $useRollingSevenDayPeriod = false, string $prison = 'ringerike'): array
    {
        return $this->getUpcomingCompetitionMatches($now, 'premier-league', $operation, $limit, $useRollingSevenDayPeriod, $prison);
    }

    /**
     * Whole football matches in the ISO calendar week, plus the night to the
     * following Monday until 06:00.  TV-guide start time is authoritative;
     * SportsNext is deliberately not required for an entry to be shown.
     */
    public function getWeeklyFootballMatches(CarbonInterface $now, string $prison, string $operation, int $weekOffset = 0): array
    {
        $now = $now->copy()->setTimezone(self::TIMEZONE);
        $weekOffset = $weekOffset === 1 ? 1 : 0;
        $weekStart = $now->copy()->startOfWeek(\Carbon\Carbon::MONDAY)->addWeeks($weekOffset);
        $weekEnd = $weekStart->copy()->endOfWeek(\Carbon\Carbon::SUNDAY);
        $displayStart = $weekOffset === 0 ? $now->copy()->startOfDay() : $weekStart->copy();
        $channels = self::channelsForPrison($prison);
        if ($channels === []) return ['weekStart' => $weekStart, 'displayStart' => $displayStart, 'weekEnd' => $weekEnd, 'matches' => [], 'mondayNightMatches' => [], 'availableDates' => [], 'missingLocalDataDates' => [], 'unpublishedDates' => [], 'hasMissingLocalData' => false, 'hasUnpublishedDates' => false, 'usingStaleData' => false, 'weekOffset' => $weekOffset, 'channelSelection' => 'Kongsvinger fengsel – under klargjøring', 'lastUpdated' => null, 'tvPending' => true];
        // VG overlaps adjacent calendar dates around midnight. Read Monday too
        // so the optional night section is complete, then deduplicate a concrete
        // listing rather than a sporting event.
        $dates = collect(range(0, $displayStart->diffInDays($weekEnd->copy()->addDay()->startOfDay())))->map(fn (int $offset) => $displayStart->copy()->addDays($offset))->all();
        $matches = [];
        $availableDates = [];
        $missingLocalDataDates = [];
        $unpublishedDates = [];
        $usingStaleData = false;
        $updatedAt = [];

        foreach ($dates as $date) {
            $keys = $this->cacheKeys($date, $channels, $prison);
            $schedule = Cache::get($keys['fresh']);
            $fromStale = false;

            if (! is_array($schedule)) {
                $schedule = Cache::get($keys['stale']);
                $fromStale = is_array($schedule);
                $usingStaleData = $usingStaleData || $fromStale;
                if (! $fromStale) {
                    // A page view only reads local data.  A missing cache entry
                    // does not prove that the source fetch for this date failed.
                    if ($date->lessThanOrEqualTo($weekEnd)) $missingLocalDataDates[] = $date;
                    continue;
                }
            }

            $timestamp = Cache::get($keys['updated']);
            if (is_string($timestamp)) {
                $updatedAt[] = \Carbon\Carbon::parse($timestamp)->setTimezone(self::TIMEZONE);
            }

            // VG answers with an empty root array outside its published date
            // window. It is a valid payload, but not evidence that no match is
            // on TV, so report it as unavailable coverage instead.
            if ($schedule === []) {
                if ($date->lessThanOrEqualTo($weekEnd)) $unpublishedDates[] = $date;
                continue;
            }

            if ($date->lessThanOrEqualTo($weekEnd)) $availableDates[] = $date;
            foreach ($schedule as $channel) {
                $channelName = trim((string) data_get($channel, 'channel.name', ''));
                $channelSlug = trim((string) data_get($channel, 'channel.slug', ''));
                if ($channelName === '' || ! in_array($channelSlug, $channels, true)) {
                    continue;
                }
                foreach (($channel['listings'] ?? []) as $listing) {
                    $competition = $this->weeklyFootballCompetition($listing);
                    $unresolved = $competition === 'Premier League' && $this->footballEventName($listing) === ''
                        && $this->broadcastType($listing) === 'Vises direkte'
                        && ! $this->listingTextContains($listing, '/\b(studio|magasin|høydepunkter|highlights|oppsummering|sammendrag)\b/ui');
                    if ($competition === null || (! $unresolved && ! $this->isWeeklyFootballFixture($listing))) {
                        continue;
                    }
                    $startsAtValue = data_get($listing, 'startsAt');
                    if (! is_string($startsAtValue) || $startsAtValue === '') {
                        continue;
                    }
                    $startsAt = \Carbon\Carbon::parse($startsAtValue)->setTimezone(self::TIMEZONE);
                    $nightToMonday = $startsAt->isSameDay($weekEnd->copy()->addDay())
                        && $startsAt->format('H:i:s') < '06:00:00';
                    if (($startsAt->lessThan($displayStart) || $startsAt->greaterThan($weekEnd)) && ! $nightToMonday) {
                        continue;
                    }
                    $name = $unresolved ? 'Kamp ikke bekreftet' : $this->formatEventName($this->footballEventName($listing));
                    // A game shown at exactly the same time on more than one
                    // channel is one choice for the reader, with all channels
                    // listed. A later showing remains its own broadcast.
                    $key = $this->weeklyMatchKey($listing, $channelSlug, $startsAt);
                    if (! isset($matches[$key])) {
                        $matches[$key] = [
                            'name' => $name,
                            'competition' => $competition,
                            'startsAt' => $startsAt,
                            'channels' => [],
                            'broadcastType' => $this->broadcastType($listing),
                            'sourceBroadcastType' => $this->broadcastType($listing),
                            'unresolved' => $unresolved,
                            'matchIdentitySource' => data_get($listing, 'matchIdentity.source', 'vg'),
                            'candidates' => $unresolved ? $this->unresolvedPremierLeagueCandidates($startsAt) : [],
                            'nightToMonday' => $nightToMonday,
                        ];
                    }
                    $matches[$key]['channels'][$channelName] = $channelName;
                }
            }
        }

        $matches = array_values(array_map(function (array $match): array {
            $match['channels'] = array_values($match['channels']);
            sort($match['channels'], SORT_NATURAL | SORT_FLAG_CASE);
            return $match;
        }, $matches));
        $matches = $this->withSportsNextMatchStatus($matches);
        usort($matches, fn (array $left, array $right) => ($left['nightToMonday'] <=> $right['nightToMonday'])
            ?: ($left['startsAt']->getTimestamp() <=> $right['startsAt']->getTimestamp()));

        $mondayNightMatches = array_values(array_filter($matches, fn (array $match) => $match['nightToMonday']));
        $matches = array_values(array_filter($matches, fn (array $match) => ! $match['nightToMonday']));

        return [
            'weekStart' => $weekStart,
            'displayStart' => $displayStart,
            'weekEnd' => $weekEnd,
            'matches' => $matches,
            'mondayNightMatches' => $mondayNightMatches,
            'availableDates' => $availableDates,
            'missingLocalDataDates' => $missingLocalDataDates,
            'unpublishedDates' => $unpublishedDates,
            'hasMissingLocalData' => $missingLocalDataDates !== [],
            'hasUnpublishedDates' => $unpublishedDates !== [],
            'usingStaleData' => $usingStaleData,
            'weekOffset' => $weekOffset,
            'channelSelection' => (string) config("prisons.all.{$prison}.name", 'Ukjent fengsel'),
            // With partial coverage this is the oldest timestamp of the data
            // being shown.  The separate coverage warning makes clear that it
            // does not describe dates which are missing locally.
            'lastUpdated' => $updatedAt !== [] ? collect($updatedAt)->min() : null,
            'tvPending' => false,
        ];
    }

    /**
     * League TV boxes use the same reader-facing horizon as the two weekly
     * views: from now through next calendar week and the following Monday
     * night.  Cache reads remain strictly local.
     *
     * @return array{\Carbon\CarbonInterface, \Carbon\CarbonInterface}
     */
    private function competitionTvPeriod(CarbonInterface $now): array
    {
        $start = $now->copy()->setTimezone(self::TIMEZONE);
        $nextWeekEnd = $start->copy()->startOfWeek(\Carbon\Carbon::MONDAY)->addWeek()->endOfWeek(\Carbon\Carbon::SUNDAY);

        return [$start, $nextWeekEnd->copy()->addDay()->setTime(5, 59, 59)];
    }

    private function unresolvedPremierLeagueCandidates(CarbonInterface $startsAt): array
    {
        $configured = (int) config('services.schibsted_sports.premier_league_season_id');
        $season = app(SportsNextSeasonSelectionService::class)->effectiveSeasonId('premier_league', $configured);
        // The cache key contains the complete competition payload, not a nested cache entry.
        $cached = Cache::get('schibsted_sports.premier_league.'.$season.'.last_good');
        $fixtures = is_array($cached) ? ($cached['matches'] ?? []) : [];
        return array_values(array_filter($fixtures, fn ($fixture) => is_array($fixture)
            && ($fixture['startsAt'] ?? null) instanceof CarbonInterface
            && ! empty($fixture['homeTeam']) && ! empty($fixture['awayTeam']) && ! ($fixture['isFinished'] ?? false)
            && $fixture['startsAt']->betweenIncluded($startsAt->copy()->subMinutes(30), $startsAt->copy()->addMinutes(90))));
    }

    private function fetch(CarbonInterface $date, array $channels): array
    {
        $response = null;

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = Http::acceptJson()
                    ->connectTimeout(3)
                    ->timeout(10)
                    ->get(self::ENDPOINT, [
                        'channels' => implode(',', $channels),
                        'date' => $date->format('Y-m-d'),
                        'tz' => self::TIMEZONE,
                    ]);

                if (! $response->serverError() || $attempt === 2) {
                    break;
                }
            } catch (ConnectionException $exception) {
                if ($attempt === 2) {
                    throw $exception;
                }
            }

            usleep(250000);
        }

        if ($response === null) {
            throw new ConnectionException('VG TV-guide svarte ikke.');
        }

        $response->throw();

        try {
            $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new UnexpectedValueException('VG TV-guide returnerte ugyldig JSON.', 0, $exception);
        }

        if (! $this->isValidSchedule($payload)) {
            throw new UnexpectedValueException('VG TV-guide mangler forventede programdata.');
        }

        return $payload;
    }

    private function isCompetitionBroadcast(mixed $listing, array $definition): bool
    {
        if (($definition['label'] ?? null) === 'Carabao Cup') {
            return $this->weeklyFootballCompetition($listing) === 'Carabao Cup';
        }
        return is_array($listing)
            && data_get($listing, 'title.type') === 'sportsTitle'
            && data_get($listing, 'title.title') === $definition['title'];
    }

    private function weeklyFootballCompetition(mixed $listing): ?string
    {
        if (! is_array($listing) || data_get($listing, 'title.type') !== 'sportsTitle') {
            return null;
        }

        $titleId = (int) data_get($listing, 'title.id', 0);
        if (isset(self::WEEKLY_FOOTBALL_IDENTIFIERS[$titleId])) {
            return self::WEEKLY_FOOTBALL_IDENTIFIERS[$titleId];
        }

        $slug = (string) data_get($listing, 'title.slug', '');
        if (isset(self::WEEKLY_FOOTBALL_SLUGS[$slug])) {
            return self::WEEKLY_FOOTBALL_SLUGS[$slug];
        }

        $title = (string) data_get($listing, 'title.title', '');
        // SportsNext also uses «League Cup» for Scotland. Require an explicit
        // English country marker or the verified tournament ID for this alias.
        if (strcasecmp($title, 'League Cup') === 0
            && ((int) data_get($listing, 'tournament.id') === 39
                || (int) data_get($listing, 'sportsEvent.tournament.id') === 39
                || in_array(data_get($listing, 'tournament.countryCode', data_get($listing, 'title.countryCode')), ['_gb-eng', 'eng'], true))) {
            return 'Carabao Cup';
        }
        if (isset(self::WEEKLY_FOOTBALL_TITLES[$title])) {
            return self::WEEKLY_FOOTBALL_TITLES[$title];
        }

        if (preg_match('/^(?:Carabao Cup|EFL Cup|English League Cup|Den engelske ligacupen):\s+.+$/iu', $title)) {
            return 'Carabao Cup';
        }

        // The guide has no sport field on a listing. For the extended view we
        // accept only documented football words in VG's programme title/slug;
        // a fixture-shaped event name alone would also admit handball.
        return $this->looksLikeFootballTitle($listing) ? $title : null;
    }

    private function isWeeklyFootballFixture(array $listing): bool
    {
        $eventName = $this->footballEventName($listing);

        return $this->looksLikeFixtureName($eventName)
            && ! $this->listingTextContains($listing, '/\b(studio|magasin|høydepunkter|highlights|oppsummering|sammendrag)\b/ui');
    }

    private function footballEventName(array $listing): string
    {
        $name = trim((string) data_get($listing, 'sportsEvent.name', ''));
        if ($name === '' || strcasecmp($name, trim((string) data_get($listing, 'title.title', ''))) === 0) {
            $identity = trim((string) data_get($listing, 'matchIdentity.name', ''));
            if ($identity !== '') return $identity;
            $title = trim((string) data_get($listing, 'title.title', ''));
            if (preg_match('/^(?:Carabao Cup|EFL Cup|English League Cup|Den engelske ligacupen):\s+(.+)$/iu', $title, $matches)) {
                return trim($matches[1]);
            }
            return '';
        }
        return $name;
    }

    /**
     * Only positive evidence excludes a broadcast. In particular, neither a
     * late start nor an earlier matching pair of teams is proof of a replay:
     * leagues can schedule the same teams twice and primary coverage can be
     * delayed. SportsNext has no shared event ID with this feed, so its dates
     * are useful corroboration for operators, not a safe automatic exclusion.
     */
    private function isCertainWeeklyFootballReplay(array $listing): bool
    {
        return ($listing['isRerun'] ?? false) === true
            || $this->listingTextContains($listing, '/\b(reprise|rerun|gjenutsendelse|opptak)\b/ui');
    }

    private function listingTextContains(array $listing, string $pattern): bool
    {
        $parts = [
            data_get($listing, 'title.title'),
            data_get($listing, 'title.slug'),
            data_get($listing, 'sportsEvent.name'),
            data_get($listing, 'description'),
            data_get($listing, 'subtitle'),
            data_get($listing, 'episode.name'),
            data_get($listing, 'episode.description'),
        ];

        return preg_match($pattern, implode(' ', array_filter($parts, 'is_string'))) === 1;
    }

    private function looksLikeFootballTitle(array $listing): bool
    {
        $title = (string) data_get($listing, 'title.title', '');
        $slug = (string) data_get($listing, 'title.slug', '');
        $text = Str::lower($title.' '.$slug);

        if (preg_match('/\b(ehf|handball|håndball|ishockey|hockey|tennis|golf|basket|volleyball)\b/ui', $text) === 1) {
            return false;
        }

        return preg_match('/\b(fotball|football|premier[ -]league|eliteserien|obos|champions[ -]league|europa[ -]league|conference[ -]league|nations[ -]league|la ?liga|laliga|bundesliga|serie[ -]a|eredivisie|allsvenskan|superliga|fa[ -]cup|carabao|copa|libertadores|sudamericana|mls|liga mx|club world cup|verdensmesterskap)\b/ui', $text) === 1;
    }

    private function broadcastType(array $listing): string
    {
        if (($listing['isRerun'] ?? false) === true) return 'Reprise';
        if (($listing['isLive'] ?? false) === true) return 'Vises direkte';

        return 'Sendetype ikke oppgitt';
    }

    private function weeklyMatchKey(array $listing, string $channelSlug, \Carbon\CarbonInterface $startsAt): string
    {
        $listingId = data_get($listing, 'id');
        if (is_scalar($listingId) && (string) $listingId !== '') return 'listing:'.(string) $listingId;

        $programmeId = data_get($listing, 'sportsEvent.id')
            ?? data_get($listing, 'sportsEvent.name')
            ?? data_get($listing, 'title.id')
            ?? data_get($listing, 'simplyTvId')
            ?? data_get($listing, 'title.slug')
            ?? data_get($listing, 'title.title', 'unknown');

        return 'fallback:'.sha1($channelSlug.'|'.$startsAt->toIso8601String().'|'.(string) $programmeId);
    }

    /**
     * Read-only evidence from the local rolling TV cache. Eight preceding days
     * are intentionally used because the scheduled refresh retains that
     * period. Missing history is simply inconclusive, never a source failure.
     */
    private function weeklyOriginalBroadcasts(\Carbon\CarbonInterface $weekStart, array $channels, string $prison): array
    {
        $originals = [];
        foreach (range(-8, 7) as $offset) {
            $date = $weekStart->copy()->addDays($offset);
            $keys = $this->cacheKeys($date, $channels, $prison);
            $schedule = Cache::get($keys['fresh'], Cache::get($keys['stale']));
            if (! is_array($schedule)) continue;
            foreach ($schedule as $channel) foreach (($channel['listings'] ?? []) as $listing) {
                $eventId = data_get($listing, 'sportsEvent.id');
                $startsAt = data_get($listing, 'startsAt');
                $endsAt = data_get($listing, 'endsAt');
                if (! is_scalar($eventId) || (string) $eventId === '' || ! is_string($startsAt) || ! is_string($endsAt)
                    || ($listing['isLive'] ?? false) !== true || ($listing['isRerun'] ?? false) === true
                    || ! $this->isWeeklyFootballFixture($listing)) continue;
                $originals[(string) $eventId][] = [
                    'startsAt' => \Carbon\Carbon::parse($startsAt)->setTimezone(self::TIMEZONE),
                    'endsAt' => \Carbon\Carbon::parse($endsAt)->setTimezone(self::TIMEZONE),
                    'programme' => $this->weeklyProgrammeIdentity($listing),
                    'name' => $this->formatEventName((string) data_get($listing, 'sportsEvent.name')),
                ];
            }
        }
        return $originals;
    }

    /** A later unmarked listing is a replay only with a fully matching, ended live original. */
    private function isWeeklyFootballReplayWithEarlierOriginal(array $listing, \Carbon\CarbonInterface $startsAt, array $originals): bool
    {
        if (($listing['isLive'] ?? false) === true) return false;
        $eventId = data_get($listing, 'sportsEvent.id');
        if (! is_scalar($eventId) || ! isset($originals[(string) $eventId])) return false;
        $programme = $this->weeklyProgrammeIdentity($listing);
        $name = $this->formatEventName((string) data_get($listing, 'sportsEvent.name'));
        foreach ($originals[(string) $eventId] as $original) {
            if ($original['programme'] === $programme && $original['name'] === $name
                && $original['endsAt']->copy()->addMinutes(15)->lessThanOrEqualTo($startsAt)) return true;
        }
        return false;
    }

    private function weeklyProgrammeIdentity(array $listing): string
    {
        return (string) (data_get($listing, 'title.id') ?? data_get($listing, 'title.slug') ?? data_get($listing, 'title.title', ''));
    }

    /**
     * SportsNext is an optional, cache-only enrichment. VG and SportsNext do
     * not share an event identifier, so retain status only for a unique exact
     * home/away pair in the same supported competition on the same local date
     * and within four hours of the guide's broadcast start.
     */
    private function withSportsNextMatchStatus(array $matches): array
    {
        $sources = [
            'Premier League' => ['prefix' => 'premier_league', 'season' => 'premier_league_season_id'],
            'Carabao Cup' => ['prefix' => 'carabao_cup', 'season' => 'carabao_cup_season_id'],
            'Eliteserien' => ['prefix' => 'eliteserien', 'season' => 'eliteserien_season_id'],
            'OBOS-ligaen' => ['prefix' => 'obos_ligaen', 'season' => 'obos_ligaen_season_id'],
            'La Liga' => ['prefix' => 'la_liga', 'season' => 'la_liga_season_id'],
            'Bundesliga' => ['prefix' => 'bundesliga', 'season' => 'bundesliga_season_id'],
            'Champions League' => ['prefix' => 'champions_league', 'season' => 'champions_league_season_id'],
            'Europa League' => ['prefix' => 'europa_league', 'season' => 'europa_league_season_id'],
            'Conference League' => ['prefix' => 'conference_league', 'season' => 'conference_league_season_id'],
            'Nations League' => ['prefix' => 'nations_league', 'season' => 'nations_league_season_id'],
        ];
        $sportsNext = [];
        $updatedAt = [];

        foreach ($sources as $competition => $source) {
            $configuredSeason = (int) config('services.schibsted_sports.'.$source['season']);
            $season = app(SportsNextSeasonSelectionService::class)->effectiveSeasonId($source['prefix'], $configuredSeason);
            $cached = Cache::get('schibsted_sports.'.$source['prefix'].'.'.$season.'.last_good');
            if (! is_array($cached) || ! is_array($cached['matches'] ?? null)) continue;
            $sportsNext[$competition] = $cached['matches'];
            if (is_string($cached['sourceFetchedAt'] ?? null)) $updatedAt[] = $cached['sourceFetchedAt'];
        }

        foreach ($matches as &$match) {
            $match['matchStatusLabel'] = null;
            $match['statusLabel'] = null;
            $match['result'] = null;
            $match['isFinished'] = false;
            $match['sportsNextUpdatedAt'] = null;
            if (! isset($sportsNext[$match['competition']])) continue;
            $teams = $this->fixtureParticipants($match['name']);
            if ($teams === null) continue;
            $candidates = array_values(array_filter($sportsNext[$match['competition']], function (array $candidate) use ($teams, $match): bool {
                if (! ($candidate['startsAt'] ?? null) instanceof \Carbon\CarbonInterface) return false;
                $sameOrder = $this->normalizedTeamName((string) ($candidate['homeTeam'] ?? '')) === $this->normalizedTeamName($teams[0])
                    && $this->normalizedTeamName((string) ($candidate['awayTeam'] ?? '')) === $this->normalizedTeamName($teams[1]);
                $reversedOrder = $this->normalizedTeamName((string) ($candidate['homeTeam'] ?? '')) === $this->normalizedTeamName($teams[1])
                    && $this->normalizedTeamName((string) ($candidate['awayTeam'] ?? '')) === $this->normalizedTeamName($teams[0]);
                return ($sameOrder || $reversedOrder)
                    && $candidate['startsAt']->isSameDay($match['startsAt'])
                    && abs($candidate['startsAt']->diffInMinutes($match['startsAt'], false)) <= 240;
            }));
            if (count($candidates) > 1) {
                if ($match['broadcastType'] === 'Vises direkte') $match['broadcastType'] = 'Sendetype ikke oppgitt';
                continue;
            }
            if ($candidates === []) {
                $candidates = array_values(array_filter($sportsNext[$match['competition']], function (array $candidate) use ($teams, $match): bool {
                    if (! ($candidate['startsAt'] ?? null) instanceof \Carbon\CarbonInterface) return false;
                    $sameOrder = $this->normalizedTeamName((string) ($candidate['homeTeam'] ?? '')) === $this->normalizedTeamName($teams[0])
                        && $this->normalizedTeamName((string) ($candidate['awayTeam'] ?? '')) === $this->normalizedTeamName($teams[1]);
                    $reversedOrder = $this->normalizedTeamName((string) ($candidate['homeTeam'] ?? '')) === $this->normalizedTeamName($teams[1])
                        && $this->normalizedTeamName((string) ($candidate['awayTeam'] ?? '')) === $this->normalizedTeamName($teams[0]);
                    return ($sameOrder || $reversedOrder)
                        && $candidate['startsAt']->betweenIncluded($match['startsAt']->copy()->subDays(7), $match['startsAt']->copy()->subMinutes(180));
                }));
                if (count($candidates) !== 1) continue;
                // Three hours after kick-off leaves room for normal stoppage time,
                // extra time and a short delay.  It is only fallback evidence;
                // VG's explicit isRerun remains authoritative.
                if ($match['broadcastType'] === 'Sendetype ikke oppgitt') $match['broadcastType'] = 'Reprise';
                if ($match['broadcastType'] === 'Vises direkte') $match['broadcastType'] = 'Sendetype ikke oppgitt';
            }
            $candidate = $candidates[0];
            $match['matchStatusLabel'] = $candidate['statusLabel'] ?? null;
            $match['statusLabel'] = $match['broadcastType'] === 'Sendetype ikke oppgitt'
                ? $match['matchStatusLabel'] : $match['broadcastType'];
            $match['isFinished'] = ($candidate['isFinished'] ?? false) === true;
            $match['sportsNextUpdatedAt'] = $updatedAt !== [] ? min($updatedAt) : null;
            if ($match['isFinished'] && is_numeric($candidate['homeScore'] ?? null) && is_numeric($candidate['awayScore'] ?? null)) {
                $match['result'] = $match['broadcastType'] === 'Sendetype ikke oppgitt'
                    ? (int) $candidate['homeScore'].'–'.(int) $candidate['awayScore'] : null;
            }
        }
        unset($match);

        return $matches;
    }

    private function normalizedTeamName(string $name): string
    {
        $name = Str::lower(trim($name));
        return preg_replace('/[^\pL\pN]+/u', '', $name) ?? '';
    }

    private function looksLikeFixtureName(string $eventName): bool
    {
        return $this->fixtureParticipants($eventName) !== null;
    }

    /** @return array{string, string}|null */
    private function fixtureParticipants(string $eventName): ?array
    {
        if (preg_match('/^\s*([^–-]+?)\s+[–-]\s+([^–-]+?)\s*$/u', $eventName, $matches) !== 1) {
            return null;
        }

        $home = trim($matches[1]);
        $away = trim($matches[2]);

        return $home !== '' && $away !== '' ? [$home, $away] : null;
    }

    private function hasSupportedNorwayMensCompetition(array $listing): bool
    {
        foreach (self::SUPPORTED_NORWAY_MENS_COMPETITIONS as $competition) {
            if ((int) data_get($listing, 'title.id') === $competition['title_id']
                && data_get($listing, 'title.type') === $competition['title_type']
                && data_get($listing, 'title.title') === $competition['title']
                && data_get($listing, 'title.slug') === $competition['slug']) {
                return true;
            }
        }

        return false;
    }

    private function formatEventName(string $eventName): string
    {
        return preg_replace('/\s+-\s+/u', ' – ', trim($eventName)) ?? trim($eventName);
    }

    private function titleAlreadyContainsEvent(string $title, string $eventName): bool
    {
        return Str::contains(
            Str::lower($this->formatEventName($title)),
            Str::lower($this->formatEventName($eventName)),
        );
    }

    private function isValidSchedule(mixed $payload): bool
    {
        if (! is_array($payload) || ($payload !== [] && array_keys($payload) !== range(0, count($payload) - 1))) {
            return false;
        }

        foreach ($payload as $channel) {
            if (! is_array($channel) || ! is_array($channel['channel'] ?? null) || ! is_array($channel['listings'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * VG may return a syntactically valid schedule while omitting individual
     * requested channels or giving them an empty listings array.  Preserve a
     * non-empty value only from the exact same date and channel selection;
     * data from another date is never considered here.
     *
     * @return array{array, array{complete: bool, missing: array<int, string>, sources: array<string, string>}}
     */
    private function reconcileChannelCoverage(CarbonInterface $date, array $schedule, mixed $existing, array $channels): array
    {
        $currentBySlug = $this->channelsBySlug($schedule);
        $existingBySlug = is_array($existing) ? $this->channelsBySlug($existing) : [];
        $missing = [];
        $sources = [];

        foreach ($channels as $slug) {
            $slug = (string) $slug;
            $current = $currentBySlug[$slug] ?? null;
            $hasListings = is_array($current) && $this->channelHasListings($current);
            if ($hasListings) {
                unset($current['programDataStatus']);
                $currentBySlug[$slug] = $current;
                $sources[$slug] = 'vg';
                continue;
            }

            $missing[] = $slug;
            $strim = $this->strimChannelForDate($date, $slug);
            if ($strim !== null) {
                $strim['programDataStatus'] = 'external-fallback';
                $currentBySlug[$slug] = $strim;
                $sources[$slug] = 'strim';
                continue;
            }
            $previous = $existingBySlug[$slug] ?? null;
            if (is_array($previous) && $this->channelHasListings($previous)) {
                $previous['programDataStatus'] = 'fallback';
                $currentBySlug[$slug] = $previous;
                $sources[$slug] = 'local';
                continue;
            }

            if (is_array($current)) {
                $current['programDataStatus'] = 'missing';
                $currentBySlug[$slug] = $current;
            } elseif (($definition = $this->strimChannelDefinition($slug)) !== null) {
                $currentBySlug[$slug] = ['channel' => ['slug' => $slug, 'name' => $definition['name']], 'listings' => [], 'programDataStatus' => 'missing'];
            }
            $sources[$slug] = 'missing';
        }

        // Keep VG's order for returned channels, replacing only the rows whose
        // same-date cached values are safer. A missing channel row cannot be
        // given a trustworthy display name, so it is monitored but not invented.
        $returnedSlugs = [];
        foreach ($schedule as $index => $channel) {
            $slug = data_get($channel, 'channel.slug');
            if (is_string($slug) && isset($currentBySlug[$slug])) {
                $schedule[$index] = $currentBySlug[$slug];
                $returnedSlugs[$slug] = true;
            }
        }

        foreach ($channels as $slug) {
            $slug = (string) $slug;
            if (! isset($returnedSlugs[$slug]) && isset($currentBySlug[$slug])) {
                $schedule[] = $currentBySlug[$slug];
            }
        }

        return [$schedule, ['complete' => $missing === [], 'missing' => $missing, 'sources' => $sources]];
    }

    /** Supplement only an otherwise unidentified VG broadcast during a source refresh. */
    private function supplementFootballIdentities(CarbonInterface $date, array $schedule): array
    {
        $sources = [
            'Premier League' => 'premier_league', 'Eliteserien' => 'eliteserien',
            'OBOS-ligaen' => 'obos_ligaen', 'La Liga' => 'la_liga', 'Bundesliga' => 'bundesliga',
            'Champions League' => 'champions_league', 'Europa League' => 'europa_league',
            'Conference League' => 'conference_league', 'Nations League' => 'nations_league',
            'Carabao Cup' => 'carabao_cup',
        ];
        foreach ($schedule as &$channel) {
            $slug = (string) data_get($channel, 'channel.slug', '');
            if (($channel['programDataStatus'] ?? null) !== null || $this->strimChannelDefinition($slug) === null) continue;
            $strim = null;
            $loaded = false;
            foreach ($channel['listings'] as &$listing) {
                $competition = $this->weeklyFootballCompetition($listing);
                $eventName = trim((string) data_get($listing, 'sportsEvent.name', ''));
                if (! isset($sources[$competition]) || ($eventName !== '' && strcasecmp($eventName, trim((string) data_get($listing, 'title.title', ''))) !== 0)
                    || $this->broadcastType($listing) !== 'Vises direkte'
                    || $this->listingTextContains($listing, '/\b(studio|magasin|høydepunkter|highlights|oppsummering|sammendrag)\b/ui')) continue;
                $startValue = data_get($listing, 'startsAt');
                if (! is_string($startValue) || $startValue === '') continue;
                try { $start = \Carbon\Carbon::parse($startValue)->setTimezone(self::TIMEZONE); } catch (Throwable $exception) { continue; }
                if (! $start->isSameDay($date)) continue;
                if (! $loaded) {
                    $strim = $this->strimChannelForDate($date, $slug);
                    $loaded = true;
                }
                $nearby = array_values(array_filter($strim['listings'] ?? [], function ($item) use ($start) {
                    try { $other = \Carbon\Carbon::parse($item['startsAt'])->setTimezone(self::TIMEZONE); } catch (Throwable $exception) { return false; }
                    return $other->isSameDay($start) && abs($other->getTimestamp() - $start->getTimestamp()) <= 300;
                }));
                if (count($nearby) !== 1) continue;
                $texts = $nearby[0]['identityTexts'] ?? [];
                foreach ($texts as $text) {
                    if (! is_string($text)) continue;
                    foreach (self::WEEKLY_FOOTBALL_TITLES as $title => $label) {
                        if ($label !== $competition && (preg_match('/(?<![\pL\pN])'.preg_quote($title, '/').'(?![\pL\pN])/iu', $text)
                            || preg_match('/(?<![\pL\pN])'.preg_quote($label, '/').'(?![\pL\pN])/iu', $text))) continue 3;
                    }
                }
                $names = [];
                foreach ($texts as $text) {
                    if (! is_string($text) || ! ($teams = $this->fixtureParticipants($text))) continue;
                    $names[$this->normalizedTeamName($teams[0]).'|'.$this->normalizedTeamName($teams[1])] = $teams;
                }
                if (count($names) !== 1) continue;
                $teams = reset($names);
                $prefix = $sources[$competition];
                $configured = (int) config('services.schibsted_sports.'.$prefix.'_season_id');
                $season = app(SportsNextSeasonSelectionService::class)->effectiveSeasonId($prefix, $configured);
                $cached = Cache::get('schibsted_sports.'.$prefix.'.'.$season.'.last_good');
                $fixtures = is_array($cached) && is_array($cached['matches'] ?? null) ? $cached['matches'] : [];
                $matches = array_values(array_filter($fixtures, function ($fixture) use ($teams, $start) {
                    return is_array($fixture) && ($fixture['startsAt'] ?? null) instanceof CarbonInterface
                        && ! ($fixture['isFinished'] ?? false)
                        && $fixture['startsAt']->isSameDay($start)
                        && $fixture['startsAt']->betweenIncluded($start->copy()->subMinutes(30), $start->copy()->addMinutes(90))
                        && $this->normalizedTeamName((string) ($fixture['homeTeam'] ?? '')) === $this->normalizedTeamName($teams[0])
                        && $this->normalizedTeamName((string) ($fixture['awayTeam'] ?? '')) === $this->normalizedTeamName($teams[1]);
                }));
                if (count($matches) !== 1) continue;
                // Any fixture-shaped VG text must agree with the independent identity.
                foreach ([data_get($listing, 'title.title'), data_get($listing, 'subtitle'), data_get($listing, 'description'), data_get($listing, 'episode.name'), data_get($listing, 'episode.description')] as $text) {
                    if (! is_string($text) || ! ($vgTeams = $this->fixtureParticipants($text))) continue;
                    if ($this->normalizedTeamName($vgTeams[0]) !== $this->normalizedTeamName($teams[0]) || $this->normalizedTeamName($vgTeams[1]) !== $this->normalizedTeamName($teams[1])) continue 2;
                }
                $listing['matchIdentity'] = ['source' => 'strim', 'name' => implode(' – ', $teams), 'broadcastId' => $nearby[0]['id']];
            }
            unset($listing);
        }
        unset($channel);
        return $schedule;
    }

    /** Return a validated, date-scoped Strim backup row for the two supported channels. */
    private function strimChannelForDate(CarbonInterface $date, string $slug): ?array
    {
        $definition = $this->strimChannelDefinition($slug);
        if ($definition === null) return null;
        $cacheKey = 'tv-guide-strim.'.$date->format('Y-m-d').'.'.$slug;
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) return $cached === [] ? null : $cached;

        $lock = Cache::lock('fetch.'.$cacheKey, 45);
        if (! $lock->get()) return null;
        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) return $cached === [] ? null : $cached;
            $response = null;
            for ($attempt = 1; $attempt <= 2; $attempt++) {
                try {
                    $response = Http::acceptJson()->connectTimeout(3)->timeout(10)
                        ->get($definition['epg_url'].'/'.$date->format('Y-m-d'));
                    if (! $response->serverError() || $attempt === 2) break;
                } catch (ConnectionException $exception) {
                    if ($attempt === 2) throw $exception;
                }
                usleep(250000);
            }
            if ($response === null) throw new ConnectionException('Strim svarte ikke.');
            $response->throw();
            $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
            $channel = $this->normalizeStrimChannel($payload, $date, $slug, $definition);
            // Cache even an invalid/empty result briefly: both prison selections share it.
            Cache::put($cacheKey, $channel ?? [], now()->addMinutes(15));

            return $channel;
        } catch (Throwable $exception) {
            $this->failureNotifier->report('tv-guide-strim', 'Strim-reserve kunne ikke valideres.', [
                'operation' => $slug.'-'.$date->format('Y-m-d'), 'date' => $date->format('Y-m-d'),
                'failure_kind' => $this->failureKind($exception),
                'status' => $exception instanceof RequestException ? $exception->response?->status() : null,
            ]);
            Cache::put($cacheKey, [], now()->addMinutes(5));
            return null;
        } finally {
            $lock->release();
        }
    }

    private function normalizeStrimChannel(mixed $payload, CarbonInterface $date, string $slug, array $definition): ?array
    {
        if (! is_array($payload) || ($payload !== [] && array_keys($payload) !== range(0, count($payload) - 1))) return null;
        $listings = [];
        foreach ($payload as $item) {
            if (! is_array($item) || (int) data_get($item, 'originChannel.channelId') !== $definition['id']) continue;
            $title = trim((string) ($item['seriesName'] ?? $item['name'] ?? ''));
            $startsAt = $item['broadcastedTime'] ?? null;
            if ($title === '' || ! is_string($startsAt)) continue;
            try {
                $start = \Carbon\Carbon::parse($startsAt)->setTimezone(self::TIMEZONE);
            } catch (Throwable $exception) {
                continue;
            }
            if (! $start->isSameDay($date)) continue;
            $id = (string) ($item['broadcastId'] ?? sha1($slug.'|'.$start->toIso8601String().'|'.$title));
            $listings[] = [
                'id' => 'strim:'.$id,
                'title' => ['title' => $title],
                'startsAt' => $start->toIso8601String(),
                'endsAt' => is_string($item['broadcastedTimeEnd'] ?? null) ? $item['broadcastedTimeEnd'] : null,
                'identityTexts' => array_values(array_filter([$item['name'] ?? null, $item['seriesName'] ?? null, data_get($item, 'card.title'), $item['description'] ?? null, $item['synopsis'] ?? null], 'is_string')),
            ];
        }
        if ($listings === []) return null;
        usort($listings, fn (array $left, array $right) => strcmp($left['startsAt'], $right['startsAt']));

        return ['channel' => ['slug' => $slug, 'name' => $definition['name']], 'listings' => array_values($listings)];
    }

    /** @return array{id: int, name: string, epg_url: string}|null */
    private function strimChannelDefinition(string $slug): ?array
    {
        $definition = config('tv_guide.strim_channels.'.$slug);

        if (! is_array($definition)
            || ! is_int($definition['id'] ?? null)
            || ! is_string($definition['name'] ?? null)
            || ! is_string($definition['epg_url'] ?? null)
            || ! str_starts_with($definition['epg_url'], 'https://contentsearch.rikstv.no/1/channel/')) {
            return null;
        }

        return $definition;
    }

    /** One persistent row per channel/date, not one duplicate for each prison selection. */
    private function recordChannelHealth(CarbonInterface $date, string $selection, array $channels, array $coverage): void
    {
        if ($date->greaterThan(now(self::TIMEZONE)->startOfDay())) return;
        foreach ($channels as $slug) {
            $slug = (string) $slug;
            if ($this->primaryPrisonForChannel($slug) !== $selection) continue;
            $source = $coverage['sources'][$slug] ?? 'vg';
            $missing = in_array($slug, $coverage['missing'], true);
            $prisons = $this->prisonsForChannel($slug);
            $description = 'VG TV-guide '.$slug.' – '.implode(', ', $prisons).' – '.$date->format('Y-m-d');
            $message = match ($source) {
                'strim' => 'VG mangler programdata; Strim leverer reserve.',
                'local' => 'VG mangler programdata; tidligere lokal cache vises.',
                'missing' => 'VG mangler programdata; ingen brukbar reserve.',
                default => null,
            };
            app(ExternalDataMonitor::class)->checked('tv-guide-vg-channel', $date->format('Y-m-d').'|'.$slug, 'tv', $description, $date->isSameDay(now(self::TIMEZONE)), ! $missing, ! $missing || $source !== 'missing', $message, $date->copy()->endOfDay()->setTimezone(config('app.timezone')));
        }
    }

    private function prisonsForChannel(string $slug): array
    {
        return collect(config('prisons.all', []))->filter(fn (array $prison) => in_array($slug, $prison['tv_channels'] ?? [], true))->map(fn (array $prison) => $prison['name'])->values()->all();
    }

    private function primaryPrisonForChannel(string $slug): ?string
    {
        foreach (config('prisons.all', []) as $key => $prison) if (in_array($slug, $prison['tv_channels'] ?? [], true)) return $key;
        return null;
    }

    /** @return array<string, array> */
    private function channelsBySlug(array $schedule): array
    {
        $result = [];
        foreach ($schedule as $channel) {
            $slug = data_get($channel, 'channel.slug');
            if (is_string($slug) && $slug !== '' && is_array($channel)) {
                $result[$slug] = $channel;
            }
        }

        return $result;
    }

    private function channelHasListings(array $channel): bool
    {
        return is_array($channel['listings'] ?? null) && $channel['listings'] !== [];
    }

    private function scheduleHasListings(array $schedule): bool
    {
        foreach ($schedule as $channel) {
            if (is_array($channel) && $this->channelHasListings($channel)) {
                return true;
            }
        }

        return false;
    }

    private function cacheKeys(CarbonInterface $date, array $channels, string $selection): array
    {
        $identity = $date->format('Y-m-d').'|'.self::TIMEZONE.'|'.$selection.'|'.implode(',', $channels);
        $suffix = $date->format('Y-m-d').'.'.sha1($identity);

        return [
            'fresh' => 'tv-guide-vg.fresh.'.$suffix,
            'stale' => 'tv-guide-vg.stale.'.$suffix,
            'updated' => 'tv-guide-vg.updated.'.$suffix,
        ];
    }

    /** Resolve historical operation labels while keeping prison caches isolated. */
    private function cacheSelection(array $channels, ?string $selection): string
    {
        $selection = (string) $selection;
        foreach (array_keys(config('prisons.all', [])) as $prison) {
            if ($selection === $prison || str_starts_with($selection, $prison.'-')) {
                return $prison;
            }
        }

        $matches = [];
        foreach (config('prisons.all', []) as $prison => $definition) {
            if (is_array($definition) && array_values($definition['tv_channels'] ?? []) === array_values($channels)) {
                $matches[] = $prison;
            }
        }

        if ($matches === []) {
            foreach (config('prisons.all', []) as $prison => $definition) {
                if (is_array($definition) && $channels !== []
                    && array_diff($channels, $definition['tv_channels'] ?? []) === []) {
                    $matches[] = $prison;
                }
            }
        }

        // Preserve the pre-prison API behaviour for callers that use an
        // ad-hoc channel subset and an old generic operation label.
        return count($matches) === 1 ? $matches[0] : 'ringerike';
    }

    /**
     * A successful source response is only a successful refresh once every
     * local value needed by readers has been persisted. Cache stores may
     * signal a write failure by returning false rather than throwing.
     */
    private function storeSchedule(array $keys, array $schedule, bool $complete): void
    {
        $freshStored = Cache::put($keys['fresh'], $schedule, now()->addSeconds(self::FRESH_TTL_SECONDS));
        $staleStored = Cache::forever($keys['stale'], $schedule);
        $updatedStored = ! $complete || Cache::forever($keys['updated'], now()->toIso8601String());

        if (! $freshStored || ! $staleStored || ! $updatedStored || Cache::get($keys['stale']) !== $schedule) {
            throw new RuntimeException('TV-guide-data kunne ikke lagres i lokal cache.');
        }
    }

    private function failureKind(Throwable $exception): string
    {
        if ($exception instanceof ConnectionException) {
            return 'connection_exception';
        }

        if ($exception instanceof RequestException) {
            return 'http_status';
        }

        if ($exception instanceof JsonException) {
            return 'invalid_json';
        }

        if ($exception instanceof UnexpectedValueException && $exception->getPrevious() instanceof JsonException) {
            return 'invalid_json';
        }

        if ($exception instanceof UnexpectedValueException) {
            return 'invalid_payload';
        }

        return 'unexpected_error';
    }

    private function summary(Throwable $exception): string
    {
        if ($exception instanceof RequestException) {
            return 'VG TV-guide svarte med HTTP-status '.$exception->response?->status().'.';
        }

        if ($exception instanceof ConnectionException) {
            return 'VG TV-guide kunne ikke nås.';
        }

        if ($exception instanceof UnexpectedValueException) {
            return $exception->getMessage();
        }

        return 'VG TV-guide kunne ikke hentes.';
    }
}
