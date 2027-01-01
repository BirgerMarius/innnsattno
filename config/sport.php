<?php

// Season keys refer to services.schibsted_sports.competitions. Timed badges
// use the same configuration keys as config/planned_timed_elements.php.
return [
    'categories' => [
        'Norsk fotball' => [
            ['name' => 'Eliteserien', 'route' => 'prison.eliteserien.index', 'season' => 'eliteserien'],
            ['name' => 'OBOS-ligaen', 'route' => 'prison.obos-ligaen.index', 'season' => 'obos_ligaen'],
        ],
        'Internasjonal fotball' => [
            ['name' => 'Premier League', 'route' => 'prison.premier-league.index', 'season' => 'premier_league'],
            ['name' => 'La Liga', 'route' => 'prison.la-liga.index', 'season' => 'la_liga'],
            ['name' => 'Bundesliga', 'route' => 'prison.bundesliga.index', 'season' => 'bundesliga'],
            ['name' => 'Carabao Cup', 'route' => 'prison.carabao-cup.index'],
        ],
        'Europeiske cuper' => [
            ['name' => 'Champions League', 'route' => 'prison.champions-league.index', 'season' => 'champions_league'],
            ['name' => 'Europa League', 'route' => 'prison.europa-league.index', 'season' => 'europa_league'],
            ['name' => 'Conference League', 'route' => 'prison.conference-league.index', 'season' => 'conference_league'],
        ],
        'Landslagsfotball' => [
            ['name' => 'Nations League', 'route' => 'prison.nations-league.index', 'season' => 'nations_league', 'badge' => ['start' => 'nations_league_badge.starts_at', 'days' => 'nations_league_badge.duration_days']],
        ],
        'Håndball' => [
            ['name' => 'Håndball-EM', 'route' => 'prison.handball-euro', 'icon' => '🤾', 'description' => 'Kamper, resultater og tabeller'],
        ],
    ],
];
