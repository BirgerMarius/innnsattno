<?php

// Bare kontrollsummer i Git. Ingen klokkeslett eller godkjenningsmarkører.
$manifest = file_get_contents(__DIR__.'/prayer-reserve-2027.json');

return [
    'directory' => storage_path('app/prayer-reserve'),
    'manifest' => hash('sha256', $manifest),
    'months' => json_decode($manifest, true, 4, JSON_THROW_ON_ERROR),
    'version' => '1.40.1',
    'places' => [
        'ringerike' => ['id' => 146, 'code' => 'NO3305', 'name' => 'Ringerike', 'coordinates' => [60.327406, 10.021763]],
        'ilseng' => ['id' => 199, 'code' => 'NO3413', 'name' => 'Stange', 'coordinates' => [60.625323, 11.382748]],
        'kongsvinger' => ['id' => 153, 'code' => 'NO3401', 'name' => 'Kongsvinger', 'coordinates' => [60.18991, 12.216036]],
    ],
    // Norway i certification.json for v1.40.1 og main 30.12.2026. checkedAt varierer.
    'norway' => [
        'certified' => true, 'revision' => 1, 'places' => 358,
        'checks' => [[
            'tables' => 'Norway — Islamsk Råd Norge’s times',
            'places' => 358, 'times' => 1568040, 'off' => 0, 'offWithoutCorrections' => 67,
            'from' => '2026-01-01', 'to' => '2027-12-31',
        ]],
        'corrections' => [
            'from' => '2026-01-01', 'to' => '2027-12-31', 'entries' => 67,
            'sha256' => 'ed10d616e19e0841bed4b03135350d3b6c14fd1e690643eb24e1da39ecf716ae',
        ],
    ],
];
