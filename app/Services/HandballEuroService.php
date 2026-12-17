<?php

namespace App\Services;

use App\Services\Schibsted\SchibstedSportsClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

class HandballEuroService
{
    private const SEASON = 9041;
    private const KEY = 'handball-euro-2026.';

    public function __construct(private SchibstedSportsClient $client, private ExternalDataFailureNotifier $notifier) {}

    public function refresh(string $endpoint): bool
    {
        if (! in_array($endpoint, ['schedule', 'standings'], true)) return false;
        $lock = Cache::lock(self::KEY.'lock.'.$endpoint, 45);
        if (! $lock->get()) return false;
        try {
            $response = $this->client->request('/tournaments/seasons/'.self::SEASON.'/'.$endpoint, ['cache' => false]);
            $payload = $response['json'] ?? null;
            if (! ($response['is_successful'] ?? false) || ! $this->valid($endpoint, $payload)) {
                throw new \UnexpectedValueException('SportsNext svarte ikke med gyldige EM-data.');
            }
            Cache::forever(self::KEY.$endpoint, ['data' => $payload, 'updated' => now()->toIso8601String()]);
            Cache::forget(self::KEY.'failed.'.$endpoint);
            $this->notifier->reportSuccess('sportsnext-handball', 'euro-2026-'.$endpoint);
            return true;
        } catch (Throwable $exception) {
            Cache::forever(self::KEY.'failed.'.$endpoint, true);
            $this->notifier->report('sportsnext-handball', 'Kunne ikke oppdatere håndball-EM.', ['operation' => 'euro-2026-'.$endpoint, 'failure_kind' => 'source_error']);
            return false;
        } finally {
            $lock->release();
        }
    }

    private function valid(string $endpoint, mixed $data): bool
    {
        $items = $endpoint === 'schedule' ? 'events' : 'standings';
        if (! is_array($data) || (int) data_get($data, 'tournament.id') !== 114 || (int) data_get($data, 'tournamentSeason.id') !== self::SEASON || ! is_array($data['participants'] ?? null) || empty($data[$items]) || ! is_array($data[$items])) return false;
        foreach ($data[$items] as $item) {
            if (! is_array($item)) return false;
            if ($endpoint === 'schedule') {
                if (! isset($item['id'], $item['status']['type']) || ! is_string($item['startDate'] ?? null) || trim($item['startDate']) === '' || ! is_array($item['participantIds'] ?? null) || count($item['participantIds']) !== 2) return false;
                try { Carbon::parse($item['startDate']); } catch (Throwable $exception) { return false; }
                foreach ($item['participantIds'] as $id) if (! isset($data['participants'][$id]['name'])) return false;
            } else {
                if (! isset($item['groupName']) || ! is_array($item['teamStandings'] ?? null)) return false;
                foreach ($item['teamStandings'] as $team) {
                    if (! isset($team['teamId'], $team['rank'], $team['played'], $team['goalsFor'], $team['goalsAgainst'], $team['points']) || ! isset($data['participants'][$team['teamId']]['name'])) return false;
                }
            }
        }
        return true;
    }

    public function data(string $prison, TvGuideService $tv): array
    {
        $schedule = Cache::get(self::KEY.'schedule', []);
        $standing = Cache::get(self::KEY.'standings', []);
        $payload = $schedule['data'] ?? [];
        $participants = $payload['participants'] ?? [];
        $matches = [];
        foreach ($payload['events'] ?? [] as $event) {
            $ids = $event['participantIds'];
            $teams = array_map(fn ($id) => $this->team($participants[$id] ?? []), $ids);
            $start = Carbon::parse($event['startDate'])->setTimezone('Europe/Oslo');
            $stage = data_get($event, 'tournament.stage');
            // EHF and the rights holder both publish 18:00. SportsNext currently says 18:30.
            if ($stage === 'final' && $start->format('Y-m-d H:i') === '2026-12-20 18:30') $start->setTime(18, 0);
            $status = data_get($event, 'status.type');
            $score = null;
            if (in_array($status, ['finished', 'live', 'inProgress'], true) && isset($event['results'][$ids[0]]['runningScore'], $event['results'][$ids[1]]['runningScore'])) {
                $score = $event['results'][$ids[0]]['runningScore'].'–'.$event['results'][$ids[1]]['runningScore'];
            }
            $phase = $this->phase($event['tournament'] ?? []);
            $matches[] = ['id' => $event['id'], 'start' => $start, 'home' => $teams[0], 'away' => $teams[1], 'phase' => $phase, 'score' => $score, 'status' => $status, 'channels' => []];
        }
        // EHF's schedule includes these matches before SportsNext publishes them.
        if ($matches !== []) {
            foreach ([['Kamp om 5. plass', '2026-12-18 15:00'], ['Semifinale', '2026-12-18 17:45'], ['Semifinale', '2026-12-18 20:30']] as [$phase, $time]) {
                $date = Carbon::parse($time, 'Europe/Oslo');
                $exists = collect($matches)->contains(fn ($match) => $match['start']->isSameDay($date) && abs($match['start']->diffInMinutes($date, false)) <= 30 && ! str_contains(mb_strtolower($match['phase']), 'hovedrunde'));
                if (! $exists) $matches[] = ['id' => 'ehf-'.$time, 'start' => $date, 'home' => 'Lag ikke avklart', 'away' => 'Lag ikke avklart', 'phase' => $phase, 'score' => null, 'status' => 'notStarted', 'channels' => []];
            }
        }
        usort($matches, fn ($a, $b) => $a['start']->timestamp <=> $b['start']->timestamp);
        $matches = $this->attachTv($matches, $prison, $tv);
        $groups = [];
        foreach (data_get($standing, 'data.standings', []) as $group) {
            $rows = [];
            foreach ($group['teamStandings'] as $row) {
                $team = data_get($standing, 'data.participants.'.$row['teamId'], []);
                if (($team['isVirtual'] ?? false) === true) continue;
                $rows[] = $row + ['name' => $this->team($team)];
            }
            if ($rows !== []) $groups[] = ['name' => $group['stageName'] ?? 'Gruppe '.$group['groupName'], 'rows' => $rows];
        }
        return ['matches' => $matches, 'groups' => $groups, 'scheduleUpdated' => $schedule['updated'] ?? null, 'standingsUpdated' => $standing['updated'] ?? null, 'failed' => Cache::get(self::KEY.'failed.schedule', false) || Cache::get(self::KEY.'failed.standings', false)];
    }

    private function phase(array $tournament): string
    {
        $stage = $tournament['stage'] ?? null;
        $name = $tournament['stageName'] ?? '';
        $specific = match ($stage) {
            '5thPlaceFinal' => 'Kamp om 5. plass',
            'quarterfinal' => 'Kvartfinale',
            'semifinal' => 'Semifinale',
            '3rdPlaceFinal' => 'Bronsefinale',
            'final' => 'Finale',
            default => null,
        };
        if ($specific !== null) return $specific;

        $label = trim((string) preg_replace('/^.*,\s*/u', '', $name));
        $translated = match (mb_strtolower($label)) {
            'placement match for 5th' => 'Kamp om 5. plass',
            'quarterfinal' => 'Kvartfinale',
            'semifinal' => 'Semifinale',
            'third place match' => 'Bronsefinale',
            'final' => 'Finale',
            'knockout stage' => 'Sluttspill',
            default => null,
        };
        return $translated ?? (($tournament['phaseType'] ?? null) === 'cup' ? 'Sluttspill' : ($name ?: 'Sluttspill'));
    }

    private function team(array $team): string
    {
        return ($team['isVirtual'] ?? false) || empty($team['name']) ? 'Lag ikke avklart' : $team['name'];
    }

    private function attachTv(array $matches, string $prison, TvGuideService $tv): array
    {
        $channels = TvGuideService::channelsForPrison($prison);
        $dates = [];
        foreach ($matches as $match) {
            $date = $match['start']->format('Y-m-d');
            if (! isset($dates[$date]) && $channels !== []) $dates[$date] = $tv->getSchedule($match['start'], $channels, $prison);
        }
        foreach ($matches as &$match) {
            if ($match['home'] === 'Lag ikke avklart' || $match['away'] === 'Lag ikke avklart') continue;
            foreach ($dates[$match['start']->format('Y-m-d')] ?? [] as $channel) {
                $slug = data_get($channel, 'channel.slug');
                if (! in_array($slug, $channels, true)) continue;
                foreach ($channel['listings'] ?? [] as $listing) {
                    $title = (string) data_get($listing, 'title.title', '');
                    $name = (string) data_get($listing, 'sportsEvent.name', '');
                    $text = mb_strtolower(implode(' ', [$title, $name, data_get($listing, 'description', ''), data_get($listing, 'subtitle', '')]));
                    if (($listing['isLive'] ?? false) !== true || ($listing['isRerun'] ?? false) === true || ! preg_match('/håndball.em.*kvinner/iu', $title) || preg_match('/reprise|studio|magasin|oppsummering|høydepunkter|sammendrag|opptak/iu', $text)) continue;
                    $normalize = fn ($value) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
                    $parts = preg_split('/\s+[-–—]\s+/u', trim($name));
                    if (count($parts) !== 2 || $normalize($parts[0]) !== $normalize($match['home']) || $normalize($parts[1]) !== $normalize($match['away'])) continue;
                    try { $start = Carbon::parse($listing['startsAt'])->setTimezone('Europe/Oslo'); } catch (Throwable $e) { continue; }
                    if (abs($start->diffInMinutes($match['start'], false)) > 90) continue;
                    $match['channels'][$slug] = ['name' => data_get($channel, 'channel.name', $slug), 'start' => $start];
                }
            }
            $match['channels'] = array_values($match['channels']);
        }
        unset($match);
        return $matches;
    }
}
