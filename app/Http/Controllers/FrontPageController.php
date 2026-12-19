<?php

namespace App\Http\Controllers;

use App\Services\ChangeHistoryService;
use App\Services\FlagDayService;
use App\Services\FrontPageThemeResolver;
use App\Services\NamedayService;
use App\Services\LocalNewsService;
use App\Services\CorrectionalNewsService;
use App\Services\TimedVisibilityService;
use App\Services\PrisonContext;
use App\Services\SportsNextSeasonSelectionService;
use App\Services\FootballSeasonLabelFormatter;
use App\Services\WeatherForecastService;
use Illuminate\Support\Carbon;

class FrontPageController extends Controller
{
    public function __construct(private TimedVisibilityService $timedVisibility)
    {
    }

    public function index(LocalNewsService $localNews, CorrectionalNewsService $correctionalNews, FlagDayService $flagDays, NamedayService $namedays, ChangeHistoryService $changeHistory, FrontPageThemeResolver $themeResolver, PrisonContext $prisons, SportsNextSeasonSelectionService $seasons, FootballSeasonLabelFormatter $footballSeasonLabels, ?string $prison = null)
    {
        return $this->frontPage(
            $localNews,
            $correctionalNews,
            $flagDays,
            $namedays,
            $changeHistory,
            $themeResolver->resolve(), false, $prisons->prison($prison), $seasons, $footballSeasonLabels
        );
    }

    public function preview(string $theme, LocalNewsService $localNews, CorrectionalNewsService $correctionalNews, FlagDayService $flagDays, NamedayService $namedays, ChangeHistoryService $changeHistory)
    {
        $themes = config('front_page_themes.themes', []);

        abort_unless(isset($themes[$theme]), 404);

        return $this->frontPage($localNews, $correctionalNews, $flagDays, $namedays, $changeHistory, $themes[$theme], true);
    }

    public function overview()
    {
        return view('design-test.index', ['themes' => config('front_page_themes.themes', [])]);
    }

    private function frontPage(LocalNewsService $localNews, CorrectionalNewsService $correctionalNews, FlagDayService $flagDays, NamedayService $namedays, ChangeHistoryService $changeHistory, ?array $theme = null, bool $isThemePreview = false, ?array $prison = null, ?SportsNextSeasonSelectionService $seasons = null, ?FootballSeasonLabelFormatter $footballSeasonLabels = null)
    {
        $today = Carbon::now(FlagDayService::TIMEZONE);
        $prison ??= app(PrisonContext::class)->prison();
        $footballSeasonLabels ??= app(FootballSeasonLabelFormatter::class);

        $localNewsResult = ($prison['features']['local_news'] ?? false)
            ? $localNews->latestWithStatus($prison['slug'])
            : ['articles' => [], 'status' => 'disabled'];

        return view('tv.guide', [
            'changeHistory' => $changeHistory->get(),
            'flagDayOverview' => $flagDays->overview(),
            'localNews' => array_slice($localNewsResult['articles'], 0, 3),
            'localNewsStatus' => $localNewsResult['status'],
            'localNewsSource' => $prison['local_news'] ?? null,
            'correctionalNews' => $correctionalNews->frontPage(),
            'isThemePreview' => $isThemePreview,
            'theme' => $theme,
            'prison' => $prison,
            'frontPageWeather' => ($prison['features']['weather'] ?? false)
                ? app(WeatherForecastService::class)->frontPageForecast($prison['slug']) : null,
            'prisons' => config('prisons.all'),
            'sportsNextSeasonLabels' => collect(config('services.schibsted_sports.competitions', []))->mapWithKeys(function ($definition, $key) use ($seasons, $footballSeasonLabels) { $id = $seasons?->effectiveSeasonId($key, (int) config('services.schibsted_sports.'.$definition['season_config'])) ?? (int) config('services.schibsted_sports.'.$definition['season_config']); return [$key => $footballSeasonLabels?->season($seasons?->label($key, $id) ?? 'Sesong-ID: '.$id)]; })->all(),
            'todayNamedays' => $namedays->forDate($today)['names'] ?? [],
            'showNationsLeagueNewBadge' => $this->timedVisibility->isVisible(
                config('nations_league_badge.starts_at'),
                (int) config('nations_league_badge.duration_days', 7),
                $today,
            ),
            'promoteCalendar' => $this->timedVisibility->isVisible(
                config('calendar_promotion.starts_at'),
                (int) config('calendar_promotion.duration_days'),
                $today,
            ),
            'showActivitiesNewBadge' => $this->showActivitiesNewBadge($today),
            'showTidsfordrivNewBadge' => $this->showNewBadge($today, config('tidsfordriv.published_at')),
            'showFangenyttNewBadge' => $this->showFangenyttBadge($today),
            'showWeeklyFootballTvNewBadge' => $this->showNewBadge($today, config('weekly_football_tv.published_at')),
            'showPodcastRecommendation' => $this->showPodcastRecommendation($today),
            'showTrustRecommendation' => $this->timedVisibility->isVisible('2027-01-04 00:00:00', 15, $today)
                || (app()->environment('local') && request()->query('forhandsvis') === 'tillit'),
        ]);
    }

    private function showFangenyttBadge(Carbon $now): bool
    {
        $time = \App\FangenyttIssue::where('status', \App\FangenyttIssue::STATUS_PUBLISHED)->whereNotNull('published_locally_at')->max('published_locally_at');
        return $this->timedVisibility->isVisible($time ? Carbon::parse($time, config('app.timezone'))->toIso8601String() : null, 7, $now);
    }

    private function showActivitiesNewBadge(Carbon $now): bool
    {
        return $this->showNewBadge($now, config('activities.published_at'));
    }

    private function showNewBadge(Carbon $now, mixed $publishedAt): bool
    {
        return $this->timedVisibility->isVisible($publishedAt, 14, $now);
    }

    private function showPodcastRecommendation(Carbon $now): bool
    {
        $publishedAt = config('podcast_recommendation.published_at');

        return $this->timedVisibility->isVisible($publishedAt, 28, $now);
    }
}
