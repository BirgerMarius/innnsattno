<?php

// SHA-256 for de tre kontrollerte januarfilene og minuttene fra kontroll C.
// Godkjenning og aktivering ligger utenfor konfigurasjonen og Git.
return [
    'directory' => storage_path('app/prayer-reserve'),
    'ringerike' => [
        'id' => 146, 'code' => 'NO3305', 'name' => 'Ringerike',
        'file' => '71fc1fce7aaa50d2664686ef50d091276356fd4043aa9fc7bf7c0b4511a4e0a7',
        'minutes' => '6c31359ed830281d1eda37f782bfa37ae5a82910b9c3f1de3c6c114ad4446bda',
    ],
    'ilseng' => [
        'id' => 199, 'code' => 'NO3413', 'name' => 'Stange',
        'file' => '14b723c0388b1bb26fbc136a9d1c1f789a7d98fbb18cf6736978362806a999fb',
        'minutes' => '9641ba255524563fbb0a70d1421de8adf438cc8518b08eb291a5f26e23c6a4ed',
    ],
    'kongsvinger' => [
        'id' => 153, 'code' => 'NO3401', 'name' => 'Kongsvinger',
        'file' => '83baaa4e2f25c432b08799f8ef56d1d8f0e580db3e5272dddc17f92668b0455e',
        'minutes' => 'c5380812bd93594bc9e040cc29313993eb765a859551314ea5745a5ca3ce05cb',
    ],
];
