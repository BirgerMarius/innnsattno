<?php

return [
    // Explicit activation only after IRN has confirmed the method.
    'active' => env('PRAYER_V3_ACTIVE', false),
    'sync' => env('PRAYER_V3_SYNC', false),
    'base_url' => env('PRAYER_V3_BASE_URL', 'https://open-api.bonnetid.no'),
    'next_year_from_month' => 10,
];
