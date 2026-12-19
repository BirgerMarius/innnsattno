<?php

namespace App\Services;

use App\FangenyttIssue;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class FangenyttBadgeService
{
    public const DURATION_DAYS = 7;

    public function startsAt(): ?string
    {
        $time = FangenyttIssue::where('status', FangenyttIssue::STATUS_PUBLISHED)
            ->whereNotNull('published_locally_at')->max('published_locally_at');

        return $time ? Carbon::parse($time, config('app.timezone'))->toIso8601String() : null;
    }

    public function isVisible(CarbonInterface $now): bool
    {
        return app(TimedVisibilityService::class)->isVisible($this->startsAt(), self::DURATION_DAYS, $now);
    }
}
