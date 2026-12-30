<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class PlannedSiteChangesService
{
    public function __construct(
        private FrontPageThemeResolver $themes,
        private FlagDayService $flagDays,
        private ClockChangeReminderService $clockChanges,
        private DailyWordService $dailyWords,
        private TimedVisibilityService $timedVisibility,
        private FangenyttBadgeService $fangenyttBadge,
        private SportsNextSeasonSelectionService $seasons,
        private PrayerReserve $prayerReserve,
    ) {
    }

    /**
     * @return array<int, array{date: CarbonImmutable, title: string, description: string, type: string}>
     */
    public function upcoming(?CarbonInterface $from = null): array
    {
        $now = $from
            ? CarbonImmutable::instance($from)->setTimezone(FlagDayService::TIMEZONE)
            : CarbonImmutable::now(FlagDayService::TIMEZONE);
        $today = $now->startOfDay();

        $themeChanges = array_map(function (array $change): array {
            $fromTheme = $change['from']['name'] ?? 'Ingen tema';
            $toTheme = $change['to']['name'] ?? 'Standardtema';

            return [
                'date' => $change['date'],
                'title' => 'Grafisk tema endres',
                'description' => $fromTheme.' → '.$toTheme,
                'type' => 'theme',
                'preview' => ['kind' => 'theme', 'theme' => $change['to']],
            ];
        }, $this->themes->upcomingChanges($today));

        $mourningChanges = array_map(function (array $change): array {
            $notice = $this->flagDays->mourningFlagging($change['date']);

            return [
                'date' => $change['date'],
                'title' => $change['title'],
                'description' => $change['description'],
                'type' => 'mourning',
                'preview' => ['kind' => 'mourning', 'title' => $notice['title'] ?? $change['title'], 'message' => $notice['message'] ?? null, 'hidden' => $notice === null],
            ];
        }, $this->flagDays->upcomingMourningChanges($today));

        $changes = array_values(array_filter(
            array_merge($themeChanges, $mourningChanges, $this->upcomingDailyWords($today), $this->clockChanges->upcomingChanges($now), $this->timedVisibilityChanges(), $this->seasonCandidates($now)),
            fn (array $change) => ($change['season_candidate'] ?? false) || $change['date']->greaterThan($now)
        ));

        usort($changes, fn (array $a, array $b) => $a['date']->getTimestamp() <=> $b['date']->getTimestamp());

        return $changes;
    }

    private function seasonCandidates(CarbonImmutable $now): array
    {
        $changes=[]; foreach(config('services.schibsted_sports.competitions',[]) as $key=>$definition){ $default=(int)config('services.schibsted_sports.'.$definition['season_config']); $row=$this->seasons->row($key,$default); if(!$row || !$row->candidate_season_id || in_array($row->status,['Aktuell','Byttet'],true))continue; $earliest=$row->effective_end_date?CarbonImmutable::parse($row->effective_end_date,'Europe/Oslo')->addDays((int)config('services.schibsted_sports.season_switch_grace_days',14)):null; $changes[]=['date'=>$earliest??$now,'title'=>'SportsNext-sesong avventer','description'=>$definition['name'].': valgt '.$this->seasons->effectiveSeasonId($key,$default).' · kandidat '.($row->candidate_name?:$row->candidate_season_id).' · '.$row->status_reason,'type'=>'sportsnext-season','season_candidate'=>true,'earliest'=>$earliest]; } return $changes;
    }

    public function manualTheme(): ?array
    {
        return $this->themes->manualTheme();
    }

    /**
     * Use the same 400-day planning horizon as FrontPageThemeResolver.
     * Clock-change notices replace Dagens ord in the shared header, so those
     * calendar days are intentionally absent from this public-visibility list.
     *
     * @return array<int, array{date: CarbonImmutable, title: string, description: string, type: string, word_id: string}>
     */
    public function upcomingDailyWords(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now(FlagDayService::TIMEZONE)->startOfDay();
        $changes = [];

        for ($offset = 1; $offset <= 400; $offset++) {
            $date = $today->addDays($offset);
            $replacementAt = $this->clockChanges->dailyWordReplacementAt($date);

            if ($replacementAt === null && $this->clockChanges->forDate($date) !== null) {
                continue;
            }

            $word = $this->dailyWords->forDate($date);

            if ($word !== null) {
                $changes[] = [
                    'date' => $replacementAt ?? $date,
                    'title' => $word['title'],
                    'description' => $word['message'],
                    'type' => 'daily-word',
                    'word_id' => $word['id'],
                ];
            }
        }

        return $changes;
    }

    /**
     * Register timed public elements here through TimedVisibilityService, so their
     * on-page visibility rule and their admin events always share one time window.
     *
     * @return array<int, array{date: CarbonImmutable, title: string, description: string, type: string}>
     */
    private function timedVisibilityChanges(): array
    {
        $changes = array_merge(
            $this->calendarPlacementChanges(),
            $this->prayerReserve->upcomingChanges(),
            $this->windowChanges($this->fangenyttBadge->startsAt(), FangenyttBadgeService::DURATION_DAYS, 'Fangenytt', 'Nyhet-merket'),
        );

        foreach (config('planned_timed_elements', []) as $element) {
            $days = (int) config($element['days_config']);
            $changes = array_merge($changes, $this->windowChanges(config($element['start']), $days, $element['name'], $element['element']));
        }

        return $changes;
    }

    private function calendarPlacementChanges(): array
    {
        $window = $this->timedVisibility->window(config('calendar_promotion.starts_at'), (int) config('calendar_promotion.duration_days'));

        return $window === null ? [] : [[
            'date' => $window['ends_at'],
            'title' => 'Kalenderknappen flyttes tilbake',
            'description' => 'Månedskalenderen returnerer automatisk til sin vanlige plass i funksjonsoversikten.',
            'type' => 'timed-visibility',
        ]];
    }

    /** @return array<int, array{date: CarbonImmutable, title: string, description: string, type: string}> */
    private function windowChanges(mixed $startsAt, int $durationInDays, string $name, string $element): array
    {
        $window = $this->timedVisibility->window($startsAt, $durationInDays);

        if ($window === null) {
            return [];
        }

        return [
            ['date' => $window['starts_at'], 'title' => $element.' vises', 'description' => $name.' blir synlig automatisk.', 'type' => 'timed-visibility', 'preview' => ['kind' => 'element', 'element' => $name]],
            ['date' => $window['ends_at'], 'title' => $element.' skjules', 'description' => $name.' skjules automatisk.', 'type' => 'timed-visibility', 'preview' => ['kind' => 'element', 'element' => $name, 'hidden' => true]],
        ];
    }
}
