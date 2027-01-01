<?php

namespace App;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class ServerMaintenanceStatus extends Model
{
    protected $guarded = [];
    protected $casts = ['packages' => 'array', 'reboot_required' => 'boolean', 'error_alert_sent' => 'boolean'];

    protected function checkedAt(): Attribute
    {
        return $this->utcTimestamp();
    }

    protected function lastSuccessAt(): Attribute
    {
        return $this->utcTimestamp();
    }

    private function utcTimestamp(): Attribute
    {
        // The production collector already supplied UTC timestamps before this cast.
        return Attribute::make(
            get: fn ($value) => $value === null ? null : Carbon::parse($value, 'UTC'),
            set: fn ($value) => $value === null ? null : Carbon::parse($value, 'UTC')->utc()->format($this->getDateFormat()),
        )->withoutObjectCaching();
    }
}
