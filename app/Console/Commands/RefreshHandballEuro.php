<?php

namespace App\Console\Commands;

use App\Services\HandballEuroService;
use Illuminate\Console\Command;

class RefreshHandballEuro extends Command
{
    protected $signature = 'handball-euro:refresh';
    protected $description = 'Oppdater kamper og tabeller for håndball-EM 2026';

    public function handle(HandballEuroService $service): int
    {
        $schedule = $service->refresh('schedule');
        $standings = $service->refresh('standings');
        $this->line('Kamper: '.($schedule ? 'oppdatert' : 'feil; beholdt siste data'));
        $this->line('Tabeller: '.($standings ? 'oppdatert' : 'feil; beholdt siste data'));
        return $schedule && $standings ? self::SUCCESS : self::FAILURE;
    }
}
