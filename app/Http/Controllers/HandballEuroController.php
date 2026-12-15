<?php

namespace App\Http\Controllers;

use App\Services\HandballEuroService;
use App\Services\TvGuideService;
use Illuminate\Http\Request;

class HandballEuroController extends Controller
{
    public function index(string $prison, Request $request, HandballEuroService $service, TvGuideService $tv)
    {
        return $this->render($prison, $request, $service, $tv, 'index');
    }

    public function tvPrint(string $prison, Request $request, HandballEuroService $service, TvGuideService $tv)
    {
        return $this->render($prison, $request, $service, $tv, 'tv-print');
    }

    public function programPrint(string $prison, Request $request, HandballEuroService $service, TvGuideService $tv)
    {
        return $this->render($prison, $request, $service, $tv, 'program-print');
    }

    private function render(string $prison, Request $request, HandballEuroService $service, TvGuideService $tv, string $view)
    {
        $data = $service->data($prison, $tv);
        $channels = TvGuideService::channelsForPrison($prison);
        $now = now('Europe/Oslo');
        $weekOffset = $request->query('uke') === 'neste' ? 1 : 0;
        $weekStart = $now->copy()->startOfWeek()->addWeeks($weekOffset);
        $weekEnd = $weekStart->copy()->endOfWeek();
        $live = collect($data['matches'])->filter(fn ($match) => in_array($match['status'], ['inProgress', 'live'], true))->values();
        $upcoming = collect($data['matches'])->filter(fn ($match) => $match['start']->gte($now) && $match['status'] === 'notStarted')->values();
        $results = collect($data['matches'])->filter(fn ($match) => $match['status'] === 'finished' && $match['score'] !== null)->sortByDesc(fn ($match) => $match['start']->timestamp)->values();
        $isNorway = fn ($match) => ($match['home'] === 'Norge' && $match['away'] !== 'Lag ikke avklart') || ($match['away'] === 'Norge' && $match['home'] !== 'Lag ikke avklart');
        $liveNorway = $live->first($isNorway);
        $nextNorway = $liveNorway ?? $upcoming->first($isNorway);
        $tvMatches = collect($data['matches'])->filter(fn ($match) => $match['channels'] !== [] && $match['start']->betweenIncluded($weekStart, $weekEnd))->values();
        return view('handball-euro.'.$view, compact('prison', 'channels', 'data', 'live', 'upcoming', 'results', 'nextNorway', 'liveNorway', 'tvMatches', 'weekOffset', 'weekStart', 'weekEnd'));
    }
}
