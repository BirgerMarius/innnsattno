<?php

namespace App\Http\Controllers;

use App\Services\FootballSeasonLabelFormatter;
use App\Services\PrisonContext;
use App\Services\SportsNextSeasonSelectionService;
use App\Services\TimedVisibilityService;

class SportController extends Controller
{
    public function index(string $prison, PrisonContext $prisons, SportsNextSeasonSelectionService $seasons, FootballSeasonLabelFormatter $formatter, TimedVisibilityService $visibility)
    {
        $categories = config('sport.categories', []);
        foreach ($categories as &$items) {
            foreach ($items as &$item) {
                if (isset($item['season'])) {
                    $key = $item['season'];
                    $definition = config('services.schibsted_sports.competitions.'.$key);
                    $default = (int) config('services.schibsted_sports.'.$definition['season_config']);
                    $id = $seasons->effectiveSeasonId($key, $default);
                    $item['season_label'] = $formatter->season($seasons->label($key, $id) ?? 'Sesong-ID: '.$id);
                }
                $item['show_badge'] = isset($item['badge']) && $visibility->isVisible(
                    config($item['badge']['start']), (int) config($item['badge']['days'])
                );
            }
            unset($item);
        }
        unset($items);

        return view('sport.index', ['prison' => $prisons->prison($prison), 'categories' => $categories]);
    }
}
