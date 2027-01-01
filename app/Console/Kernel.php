<?php

namespace App\Console;

use App\Console\Commands\DiscoverSchibstedFootball;
use App\Console\Commands\ExploreSchibstedFootball;
use App\Console\Commands\ProbeSchibstedFootball;
use App\Console\Commands\FetchNews;
use App\Console\Commands\FetchCorrectionalNews;
use App\Console\Commands\PruneNewsArticles;
use App\Console\Commands\SendExternalDataFailureDigest;
use App\Console\Commands\PruneExternalDataSourceEvents;
use App\Console\Commands\PrecacheFootballTeams;
use App\Console\Commands\ControlSportsNextSeasons;
use App\Console\Commands\SendWeeklyStatisticsReport;
use App\Console\Commands\ProcessServerMaintenanceStatus;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        DiscoverSchibstedFootball::class,
        ExploreSchibstedFootball::class,
        ProbeSchibstedFootball::class,
        FetchNews::class,
        FetchCorrectionalNews::class,
        PruneNewsArticles::class,
        SendExternalDataFailureDigest::class,
        PruneExternalDataSourceEvents::class,
        PrecacheFootballTeams::class,
        ControlSportsNextSeasons::class,
        SendWeeklyStatisticsReport::class,
        ProcessServerMaintenanceStatus::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Poll the atomically published status independently of the daily APT timer.
        $schedule->command('server-maintenance:process-status')->everyFiveMinutes()->timezone('UTC')->withoutOverlapping(5);
        $schedule->command('fangenytt:check')->dailyAt('05:30')->timezone('Europe/Oslo')->withoutOverlapping();
        // RSS feeds are not time-critical enough to justify polling every 15/30 minutes.
        $schedule->command('external-data:check-others')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('prayer:v3-sync --scheduled')->dailyAt('03:00')->timezone('Europe/Oslo')->when(fn () => config('prayer_v3.sync'))->withoutOverlapping(120);
        $schedule->command('prayer:reserve monitor')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('news:prune')->hourly()->withoutOverlapping();
        $schedule->command('external-data:refresh tv')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('external-data:refresh football')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('handball-euro:refresh')->everyFiveMinutes()->when(fn () => now('Europe/Oslo')->betweenIncluded(\Carbon\Carbon::parse('2026-12-03', 'Europe/Oslo'), \Carbon\Carbon::parse('2026-12-21', 'Europe/Oslo')))->withoutOverlapping();
        $schedule->command('sportsnext:season-control')->dailyAt('05:15')->timezone('Europe/Oslo')->withoutOverlapping();
        $schedule->command('external-data:evaluate')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('external-data:prune-events')->dailyAt('07:05')->timezone('Europe/Oslo')->withoutOverlapping();
        $schedule->command('football:precache-teams')->dailyAt('04:30')->timezone('Europe/Oslo')->withoutOverlapping();
        // The reporting command refuses incomplete post-midnight JSON and retries
        // every five minutes for the rest of Monday.
        $schedule->command('statistics:weekly-report')->cron('5-59/5 * * * 1')->timezone('Europe/Oslo')->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
