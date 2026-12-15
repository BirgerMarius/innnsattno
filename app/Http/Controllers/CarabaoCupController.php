<?php

namespace App\Http\Controllers;

use App\Services\CarabaoCupService;
use App\Services\TvGuideService;

class CarabaoCupController extends UefaCompetitionController
{
    public function __construct(CarabaoCupService $competitionService, TvGuideService $tvGuideService)
    {
        parent::__construct($competitionService, $tvGuideService);
    }

    protected function competitionName(): string { return 'Carabao Cup'; }
    protected function routePrefix(): string { return 'carabao-cup'; }
    protected function isCup(): bool { return true; }
}
