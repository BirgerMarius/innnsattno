<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\SportsNextSeasonAdminController;
use App\Http\Controllers\Admin\AdminTvPrintController;
use App\Http\Controllers\Admin\FeedbackAdminController;
use App\Http\Controllers\Admin\ProfessionalResourceAdminController;
use App\Http\Controllers\Admin\ResourceCategoryController;
use App\Http\Controllers\EliteserienController;
use App\Http\Controllers\BundesligaController;
use App\Http\Controllers\ChampionsLeagueController;
use App\Http\Controllers\ConferenceLeagueController;
use App\Http\Controllers\EuropaLeagueController;
use App\Http\Controllers\NationsLeagueController;
use App\Http\Controllers\FootballController;
use App\Http\Controllers\FeedbackSubmissionController;
use App\Http\Controllers\PremierLeagueController;
use App\Http\Controllers\LaLigaController;
use App\Http\Controllers\ObosLigaenController;
use App\Http\Controllers\ProfessionalResourceController;
use App\Http\Controllers\PrayerController;
use App\Http\Controllers\WordSearchController;
use App\Http\Controllers\SpinWheelController;
use App\Http\Controllers\MonthCalendarController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\VisitationController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\WeatherController;
use App\Http\Controllers\TodayController;
use App\Http\Controllers\ChangeHistoryController;
use App\Http\Controllers\LearningController;
use App\Http\Controllers\FrontPageController;
use App\Http\Controllers\HeaderMessageController;
use App\Http\Controllers\DailyWordPrintController;
use App\Http\Controllers\DailyWordController;
use App\Http\Controllers\Admin\DailyWordAdminController;
use App\Http\Controllers\TvPrintController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\FangenyttController;
use App\Http\Controllers\WeeklyFootballTvController;
use App\Http\Controllers\RecipeController;
use App\Http\Controllers\ActivityRoomController;
use App\Http\Controllers\Admin\NewsAdminController;
use App\Http\Controllers\Admin\NewsSourceAdminController;
use App\Services\PrintReturnUrl;
use Illuminate\Http\Request;

$prisonRoutePattern = implode('|', array_map(
    fn (string $slug) => preg_quote($slug, '#'),
    array_keys(config('prisons.all', [])),
));

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return redirect('/ringerike');
});

Route::get('/tv', [FrontPageController::class, 'index'])->name('tv');
Route::get('/{prison}/kalender', [\App\Http\Controllers\PrisonCalendarController::class, 'index'])
    ->where('prison', $prisonRoutePattern)->name('prison.calendar');
Route::get('/{prison}/aktivitetsrom', [ActivityRoomController::class, 'index'])
    ->where('prison', $prisonRoutePattern)->name('prison.activity-rooms');
Route::post('/{prison}/aktivitetsrom/tilbakemelding', [FeedbackSubmissionController::class, 'storeActivityRoom'])
    ->where('prison', $prisonRoutePattern)
    ->middleware('throttle:5,1')
    ->name('prison.activity-rooms.feedback.store');
Route::get('/{prison}', [FrontPageController::class, 'index'])
    ->where('prison', $prisonRoutePattern)->name('prison.home');
Route::get('/{prison}/dagens-ord', [DailyWordController::class, 'index'])
    ->where('prison', $prisonRoutePattern)->name('prison.daily-word.index');
Route::get('/{prison}/dagens-ord/utskrift/{word}', [DailyWordPrintController::class, 'showForPrison'])
    ->where('prison', $prisonRoutePattern)->name('prison.daily-word.print');
Route::get('/header-message', [HeaderMessageController::class, 'show'])->name('header-message.show');
Route::get('/dagens-ord/utskrift/{word}', [DailyWordPrintController::class, 'show'])->name('daily-word.print');
Route::get('/podkast/betjenten-og-psyken/les-mer', function () {
    return redirect()->away('https://www.sykehuset-innlandet.no/podkast/betjenten-og-psyken/', 302)
        ->header('Cache-Control', 'no-store');
})->name('podcast-recommendation.read-more');
Route::get('/podkast/betjenten-og-psyken/hor', function () {
    return redirect()->away('https://open.spotify.com/show/4DCB36GYqnR3D1d9WIBMHe', 302)
        ->header('Cache-Control', 'no-store');
})->name('podcast-recommendation.listen');
Route::get('/endringer', [ChangeHistoryController::class, 'index'])->name('change-history.index');

Route::get('/dagen-i-dag/{date?}', [TodayController::class, 'show'])
    ->where('date', '\\d{4}-\\d{2}-\\d{2}')
    ->name('today.show');

Route::get('/vaer', [WeatherController::class, 'index'])->name('weather.index');
Route::get('/vaer-ilseng', [WeatherController::class, 'ilseng'])->name('weather.ilseng');
Route::get('/{prison}/vaer', [WeatherController::class, 'showPrison'])->where('prison', $prisonRoutePattern)->name('prison.weather');

Route::get('/guide', function () {
    return redirect('tv');
});

Route::get('/tvguide', function () {
    return redirect('tv');
});

Route::get('/tv-guide', function () {
    return redirect('tv');
});

Route::get('/tv-guiden', function () {
    return redirect('tv');
});

Route::get('/forslag-og-tilbakemeldinger', [FeedbackSubmissionController::class, 'create'])
    ->name('feedback.create');
Route::post('/forslag-og-tilbakemeldinger', [FeedbackSubmissionController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('feedback.store');

Route::get('/fagstoff', [ProfessionalResourceController::class, 'index'])
    ->name('professional-resources.index');
Route::get('/laer-noe-nytt', [LearningController::class, 'index'])->name('learning.index');
Route::get('/laer-noe-nytt/teoriprove-klasse-b', [LearningController::class, 'drivingTheory'])->name('learning.driving-theory');
Route::get('/{prison}/laer-noe-nytt/teoriprove-klasse-b/repetisjon/utskrift', [LearningController::class, 'printRevision'])->where('prison', $prisonRoutePattern)->name('learning.print-revision');
Route::get('/{prison}/laer-noe-nytt/teoriprove-klasse-b/prove/utskrift', [LearningController::class, 'printPractice'])->where('prison', $prisonRoutePattern)->name('learning.print-practice');
Route::get('/mat-oppskrifter', [RecipeController::class, 'index'])->name('recipes.index');
Route::get('/mat-oppskrifter/utskrift', [RecipeController::class, 'printSelected'])->name('recipes.print-selected');
Route::get('/mat-oppskrifter/{recipe}', [RecipeController::class, 'show'])->name('recipes.show');
Route::get('/mat-oppskrifter/{recipe}/utskrift', [RecipeController::class, 'print'])->name('recipes.print');
Route::get('/spillforslag', [ActivityController::class, 'index'])->name('activities.index');
Route::get('/spillforslag/{activity}', [ActivityController::class, 'show'])->name('activities.show');
Route::get('/spillforslag/{activity}/utskrift', [ActivityController::class, 'print'])->name('activities.print');
Route::get('/nyheter', [NewsController::class, 'index'])->name('news.index');
Route::get('/fangenytt', [FangenyttController::class, 'index'])->name('fangenytt.index');
Route::get('/fangenytt/{number}/pdf', [FangenyttController::class, 'pdf'])
    ->whereNumber('number')
    ->name('fangenytt.pdf');
Route::get('/fangenytt/{number}/cover', [FangenyttController::class, 'cover'])
    ->whereNumber('number')
    ->name('fangenytt.cover');

Route::get('/adm', [AdminDashboardController::class, 'index'])
    ->middleware('admin.auth')
    ->name('admin.index');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])
        ->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login.store');
    Route::middleware('admin.auth')->group(function () {
        Route::post('/fangenytt/kontroller', [AdminDashboardController::class, 'checkFangenytt'])->name('fangenytt.check');
        Route::get('/design-test', [FrontPageController::class, 'overview'])->name('design-test.index');
        Route::get('/design-test/{theme}', [FrontPageController::class, 'preview'])->name('design-test.preview');
        Route::get('/tv-utskrift', AdminTvPrintController::class)->name('tv-print');
        Route::post('/logout', [AdminAuthController::class, 'logout'])
            ->name('logout');
        Route::post('/sportsnext-sesonger/{competition}/kontroller', [SportsNextSeasonAdminController::class, 'check'])->name('sportsnext-seasons.check');
        Route::patch('/sportsnext-sesonger/{competition}/automatikk', [SportsNextSeasonAdminController::class, 'automatic'])->name('sportsnext-seasons.automatic');
        Route::post('/sportsnext-sesonger/{competition}/godkjenn', [SportsNextSeasonAdminController::class, 'approve'])->name('sportsnext-seasons.approve');
        Route::post('/sportsnext-sesonger/{competition}/tilbakestill', [SportsNextSeasonAdminController::class, 'rollback'])->name('sportsnext-seasons.rollback');
        Route::post('/sportsnext-sesonger/{competition}/lest', [SportsNextSeasonAdminController::class, 'read'])->name('sportsnext-seasons.read');
        Route::post('/dagens-ord/{word}/deaktiver', [DailyWordAdminController::class, 'deactivate'])->name('daily-words.deactivate');
        Route::post('/dagens-ord/{word}/aktiver', [DailyWordAdminController::class, 'activate'])->name('daily-words.activate');
        Route::get('/fagstoff', [ProfessionalResourceAdminController::class, 'index'])
            ->name('professional-resources.index');
        Route::get('/fagstoff/opprett', [ProfessionalResourceAdminController::class, 'create'])
            ->name('professional-resources.create');
        Route::post('/fagstoff', [ProfessionalResourceAdminController::class, 'store'])
            ->name('professional-resources.store');
        Route::get('/fagstoff/kategorier', [ResourceCategoryController::class, 'index'])
            ->name('resource-categories.index');
        Route::get('/fagstoff/kategorier/opprett', [ResourceCategoryController::class, 'create'])
            ->name('resource-categories.create');
        Route::post('/fagstoff/kategorier', [ResourceCategoryController::class, 'store'])
            ->name('resource-categories.store');
        Route::get('/fagstoff/kategorier/{category}/rediger', [ResourceCategoryController::class, 'edit'])
            ->name('resource-categories.edit');
        Route::patch('/fagstoff/kategorier/{category}', [ResourceCategoryController::class, 'update'])
            ->name('resource-categories.update');
        Route::delete('/fagstoff/kategorier/{category}', [ResourceCategoryController::class, 'destroy'])
            ->name('resource-categories.destroy');
        Route::get('/fagstoff/{professionalResource}/rediger', [ProfessionalResourceAdminController::class, 'edit'])
            ->name('professional-resources.edit');
        Route::patch('/fagstoff/{professionalResource}', [ProfessionalResourceAdminController::class, 'update'])
            ->name('professional-resources.update');
        Route::get('/fagstoff/{professionalResource}/forhandsvis', [ProfessionalResourceAdminController::class, 'preview'])
            ->name('professional-resources.preview');
        Route::patch('/fagstoff/{professionalResource}/publiser', [ProfessionalResourceAdminController::class, 'publish'])
            ->name('professional-resources.publish');
        Route::patch('/fagstoff/{professionalResource}/avpubliser', [ProfessionalResourceAdminController::class, 'unpublish'])
            ->name('professional-resources.unpublish');
        Route::delete('/fagstoff/{professionalResource}', [ProfessionalResourceAdminController::class, 'destroy'])
            ->name('professional-resources.destroy');
        Route::get('/forslag', [FeedbackAdminController::class, 'index'])
            ->name('feedback.index');
        Route::patch('/forslag/{feedbackSubmission}', [FeedbackAdminController::class, 'update'])
            ->name('feedback.update');
        Route::delete('/forslag/{feedbackSubmission}', [FeedbackAdminController::class, 'destroy'])
            ->name('feedback.destroy');
        Route::get('/nyheter', [NewsAdminController::class, 'index'])->name('news.index');
        Route::patch('/nyheter/{newsArticle}', [NewsAdminController::class, 'update'])->name('news.update');
        Route::patch('/nyheter/{newsArticle}/status', [NewsAdminController::class, 'status'])->name('news.status');
        Route::get('/nyheter/kilder', [NewsSourceAdminController::class, 'index'])->name('news-sources.index');
        Route::patch('/nyheter/kilder/{newsSource}', [NewsSourceAdminController::class, 'toggle'])->name('news-sources.toggle');
        Route::post('/nyheter/kilder/{newsSource}/hent', [NewsSourceAdminController::class, 'fetch'])->name('news-sources.fetch');
    });
});

Route::get('/print', function (Request $request, PrintReturnUrl $returnUrls) {
    return redirect()->route('prison.tv-print', array_filter([
        'prison' => 'ringerike',
        'return_to' => $returnUrls->fromRequest($request),
    ]), 301);
});
Route::get('/print-ilseng', function (Request $request, PrintReturnUrl $returnUrls) {
    return redirect()->route('prison.tv-print', array_filter([
        'prison' => 'ilseng',
        'return_to' => $returnUrls->fromRequest($request),
    ]), 301);
});
Route::get('/{prison}/tv-utskrift', [TvPrintController::class, 'prison'])->where('prison', $prisonRoutePattern)->name('prison.tv-print');

if (app()->environment('local')) {
    Route::get('/test', function () {
        return '<h1>Dette er testsiden min</h1>';
    });

    Route::get('/eliteserien/test', [EliteserienController::class, 'test'])->name('eliteserien.test');
    Route::get('/premier-league/test', [PremierLeagueController::class, 'test']);
}

Route::get('/fotball', [FootballController::class, 'index']);
Route::get('/football', [FootballController::class, 'index']);
Route::get('/fotball-utskrift', [FootballController::class, 'print']);
Route::get('/ukens-fotball-pa-tv', [WeeklyFootballTvController::class, 'index'])->name('weekly-football-tv.index');
Route::get('/ukens-fotball-pa-tv/utskrift', [WeeklyFootballTvController::class, 'print'])->name('weekly-football-tv.print');
Route::get('/{prison}/ukens-fotball-pa-tv', [WeeklyFootballTvController::class, 'prisonIndex'])->where('prison', $prisonRoutePattern)->name('prison.weekly-football-tv');
Route::get('/{prison}/ukens-fotball-pa-tv/utskrift', [WeeklyFootballTvController::class, 'prisonPrint'])->where('prison', $prisonRoutePattern)->name('prison.weekly-football-tv.print');
Route::get('/eliteserien', [EliteserienController::class, 'index'])->name('eliteserien.index');
Route::get('/eliteserien/utskrift', [EliteserienController::class, 'print'])->name('eliteserien.print');
Route::get('/eliteserien/lag/{teamId}', [EliteserienController::class, 'team'])->whereNumber('teamId')->middleware('throttle:football-team-pages')->name('eliteserien.team');
Route::get('/eliteserien/lag/{teamId}/utskrift', [EliteserienController::class, 'teamPrint'])->whereNumber('teamId')->middleware('throttle:football-team-pages')->name('eliteserien.team.print');
Route::get('/champions-league', [ChampionsLeagueController::class, 'index'])->name('champions-league.index');
Route::get('/champions-league/print', [ChampionsLeagueController::class, 'print'])->name('champions-league.print');
Route::get('/champions-league/lag/{teamId}', [ChampionsLeagueController::class, 'team'])->whereNumber('teamId')->middleware('throttle:football-team-pages')->name('champions-league.team');
Route::get('/champions-league/lag/{teamId}/print', [ChampionsLeagueController::class, 'teamPrint'])->whereNumber('teamId')->middleware('throttle:football-team-pages')->name('champions-league.team.print');
Route::get('/europa-league', [EuropaLeagueController::class, 'index'])->name('europa-league.index');
Route::get('/europa-league/print', [EuropaLeagueController::class, 'print'])->name('europa-league.print');
Route::get('/europa-league/lag/{teamId}', [EuropaLeagueController::class, 'team'])->whereNumber('teamId')->middleware('throttle:football-team-pages')->name('europa-league.team');
Route::get('/europa-league/lag/{teamId}/print', [EuropaLeagueController::class, 'teamPrint'])->whereNumber('teamId')->middleware('throttle:football-team-pages')->name('europa-league.team.print');
Route::get('/conference-league', [ConferenceLeagueController::class, 'index'])->name('conference-league.index');
Route::get('/conference-league/print', [ConferenceLeagueController::class, 'print'])->name('conference-league.print');
Route::get('/conference-league/lag/{teamId}', [ConferenceLeagueController::class, 'team'])->whereNumber('teamId')->middleware('throttle:football-team-pages')->name('conference-league.team');
Route::get('/conference-league/lag/{teamId}/print', [ConferenceLeagueController::class, 'teamPrint'])->whereNumber('teamId')->middleware('throttle:football-team-pages')->name('conference-league.team.print');
Route::get('/nations-league', [NationsLeagueController::class, 'index'])->name('nations-league.index');
Route::get('/nations-league/utskrift', [NationsLeagueController::class, 'print'])->name('nations-league.print');
Route::get('/nations-league/lag/{teamId}', [NationsLeagueController::class, 'team'])->whereNumber('teamId')->middleware('throttle:football-team-pages')->name('nations-league.team');
Route::get('/nations-league/lag/{teamId}/utskrift', [NationsLeagueController::class, 'teamPrint'])->whereNumber('teamId')->middleware('throttle:football-team-pages')->name('nations-league.team.print');
Route::get('/premier-league', [PremierLeagueController::class, 'index'])->name('premier-league.index');
Route::get('/premier-league/utskrift', [PremierLeagueController::class, 'print'])->name('premier-league.print');
Route::get('/premier-league/lag/{teamId}', [PremierLeagueController::class, 'team'])->whereNumber('teamId')->middleware('throttle:football-team-pages')->name('premier-league.team');
Route::get('/premier-league/lag/{teamId}/utskrift', [PremierLeagueController::class, 'teamPrint'])->whereNumber('teamId')->middleware('throttle:football-team-pages')->name('premier-league.team.print');

Route::prefix('{prison}')->where(['prison' => $prisonRoutePattern])->name('prison.')->group(function () {
    Route::get('/sport', [\App\Http\Controllers\SportController::class, 'index'])->name('sport');
    Route::get('/carabao-cup', [\App\Http\Controllers\CarabaoCupController::class, 'index'])->name('carabao-cup.index');
    Route::get('/carabao-cup/utskrift', [\App\Http\Controllers\CarabaoCupController::class, 'print'])->name('carabao-cup.print');
    Route::get('/handball-em', [\App\Http\Controllers\HandballEuroController::class, 'index'])->name('handball-euro');
    Route::get('/handball-em/kamper-pa-tv/utskrift', [\App\Http\Controllers\HandballEuroController::class, 'tvPrint'])->name('handball-euro.tv-print');
    Route::get('/handball-em/program-og-tabeller/utskrift', [\App\Http\Controllers\HandballEuroController::class, 'programPrint'])->name('handball-euro.program-print');
    Route::get('/premier-league', [PremierLeagueController::class, 'index'])->name('premier-league.index');
    Route::get('/premier-league/utskrift', [PremierLeagueController::class, 'print'])->name('premier-league.print');
    Route::get('/premier-league/lag/{teamId}', [PremierLeagueController::class, 'team'])->whereNumber('teamId')->name('premier-league.team');
    Route::get('/premier-league/lag/{teamId}/utskrift', [PremierLeagueController::class, 'teamPrint'])->whereNumber('teamId')->name('premier-league.team.print');
    Route::get('/eliteserien', [EliteserienController::class, 'index'])->name('eliteserien.index');
    Route::get('/eliteserien/utskrift', [EliteserienController::class, 'print'])->name('eliteserien.print');
    Route::get('/eliteserien/lag/{teamId}', [EliteserienController::class, 'team'])->whereNumber('teamId')->name('eliteserien.team');
    Route::get('/eliteserien/lag/{teamId}/utskrift', [EliteserienController::class, 'teamPrint'])->whereNumber('teamId')->name('eliteserien.team.print');
    foreach (['obos-ligaen' => ObosLigaenController::class, 'la-liga' => LaLigaController::class, 'bundesliga' => BundesligaController::class] as $path => $controller) {
        Route::get('/'.$path, [$controller, 'index'])->name($path.'.index');
        Route::get('/'.$path.'/utskrift', [$controller, 'print'])->name($path.'.print');
        Route::get('/'.$path.'/lag/{teamId}', [$controller, 'team'])->whereNumber('teamId')->name($path.'.team');
        Route::get('/'.$path.'/lag/{teamId}/utskrift', [$controller, 'teamPrint'])->whereNumber('teamId')->name($path.'.team.print');
    }
    foreach (['champions-league' => ChampionsLeagueController::class, 'europa-league' => EuropaLeagueController::class, 'conference-league' => ConferenceLeagueController::class] as $path => $controller) {
        Route::get('/'.$path, [$controller, 'index'])->name($path.'.index');
        Route::get('/'.$path.'/print', [$controller, 'print'])->name($path.'.print');
        Route::get('/'.$path.'/lag/{teamId}', [$controller, 'team'])->whereNumber('teamId')->name($path.'.team');
        Route::get('/'.$path.'/lag/{teamId}/print', [$controller, 'teamPrint'])->whereNumber('teamId')->name($path.'.team.print');
    }
    Route::get('/nations-league', [NationsLeagueController::class, 'index'])->name('nations-league.index');
    Route::get('/nations-league/utskrift', [NationsLeagueController::class, 'print'])->name('nations-league.print');
    Route::get('/nations-league/lag/{teamId}', [NationsLeagueController::class, 'team'])->whereNumber('teamId')->name('nations-league.team');
    Route::get('/nations-league/lag/{teamId}/utskrift', [NationsLeagueController::class, 'teamPrint'])->whereNumber('teamId')->name('nations-league.team.print');
});

Route::get('/bonnetider', [PrayerController::class, 'ringerike'])->middleware('throttle:prayer-pages');
Route::get('/bonnetider/utskrift', [PrayerController::class, 'printRingerike'])->middleware('throttle:prayer-print-pages');

Route::get('/bonnetider-ilseng', [PrayerController::class, 'ilseng'])->middleware('throttle:prayer-pages');
Route::get('/bonnetider-ilseng/utskrift', [PrayerController::class, 'printIlseng'])->middleware('throttle:prayer-print-pages');
Route::get('/{prison}/bonnetider', [PrayerController::class, 'prison'])->where('prison', $prisonRoutePattern)->middleware('throttle:prayer-pages')->name('prison.prayer');
Route::get('/{prison}/bonnetider/utskrift', [PrayerController::class, 'prisonPrint'])->where('prison', $prisonRoutePattern)->middleware('throttle:prayer-print-pages')->name('prison.prayer.print');

use App\Http\Controllers\TidsfordrivController;

Route::get('/tidsfordriv', [TidsfordrivController::class, 'index']);
Route::get('/tidsfordriv/labyrint', fn () => redirect(app(\App\Services\PrisonContext::class)->contextUrl('/tidsfordriv')));
Route::get('/tidsfordriv/labyrint/utskrift', fn () => redirect(app(\App\Services\PrisonContext::class)->contextUrl('/tidsfordriv')));
Route::get('/tidsfordriv/prikker-og-streker', fn () => redirect(app(\App\Services\PrisonContext::class)->contextUrl('/tidsfordriv')));
Route::get('/tidsfordriv/prikker-og-streker/utskrift', fn () => redirect(app(\App\Services\PrisonContext::class)->contextUrl('/tidsfordriv')));
Route::get('/tidsfordriv/{type}/utskrift', [\App\Http\Controllers\TidsfordrivPuzzleController::class, 'print'])->where('type', 'binaer|nonogram|tallpyramide|minikryssord')->name('tidsfordriv.puzzle.print');
Route::get('/tidsfordriv/{type}', [\App\Http\Controllers\TidsfordrivPuzzleController::class, 'show'])->where('type', 'binaer|nonogram|tallpyramide|minikryssord')->name('tidsfordriv.puzzle');
Route::get('/tidsfordriv/sudoku', [TidsfordrivController::class, 'onlineSudoku'])->middleware('throttle:20,1');
Route::post('/tidsfordriv/sudoku/print', [TidsfordrivController::class, 'printSudoku']);

Route::get('/wordsearch', [WordSearchController::class, 'index']);
Route::get('/wordsearch/print', [WordSearchController::class, 'print']);
Route::get('/ordjakt', [WordSearchController::class, 'index']);
Route::get('/ordjakt/utskrift', [WordSearchController::class, 'print']);

Route::get('/quiz', [QuizController::class, 'create'])->name('quiz.create');
Route::post('/quiz', [QuizController::class, 'store'])->name('quiz.store');
Route::get('/quiz/resultat', [QuizController::class, 'show'])->name('quiz.show');
Route::get('/quiz/utskrift', [QuizController::class, 'printQuiz'])->name('quiz.print');
Route::get('/quiz/fasit', [QuizController::class, 'printAnswerKey'])->name('quiz.answer-key');

Route::get('/manedskalender', [MonthCalendarController::class, 'index'])->name('calendar.index');
Route::get('/manedskalender/utskrift', [MonthCalendarController::class, 'print'])->name('calendar.print');

Route::get('/oppdrag', [SpinWheelController::class, 'index']);
Route::redirect('/visitasjon', '/ringerike/visitasjon')->name('visitation.index');
Route::get('/{prison}/visitasjon', [VisitationController::class, 'index'])
    ->where('prison', $prisonRoutePattern)->name('prison.visitation');
