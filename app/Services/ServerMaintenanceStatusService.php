<?php

namespace App\Services;

use App\ServerMaintenanceStatus;
use Carbon\Carbon;
use JsonException;

class ServerMaintenanceStatusService
{
    public function readFile(): array
    {
        $error = $this->errorFile(config('server_maintenance.error_path'));
        $status = $this->statusFile(config('server_maintenance.status_path'));

        if (! $error) {
            return $status;
        }

        if ($status['state'] === 'ok') {
            if (! isset($error['checked_at']) || $error['checked_at']->gt($status['checked_at'])) {
                return $error + ['last_success' => $status];
            }

            return $status;
        }

        return $status['state'] === 'missing'
            || (isset($error['checked_at']) && (! isset($status['checked_at']) || $error['checked_at']->gt($status['checked_at'])))
            ? $error
            : $status;
    }

    private function statusFile($path): array
    {
        if (! is_string($path) || ! is_file($path) || ! is_readable($path)) {
            return ['state' => 'missing', 'error' => 'Statusfilen er ikke tilgjengelig.'];
        }

        try {
            $data = json_decode((string) file_get_contents($path), false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            return ['state' => 'error', 'error' => 'Statusfilen er ugyldig JSON.'];
        }

        $checkedAt = $this->timestamp($data->checked_at ?? null);
        if (($data->schema_version ?? null) !== 1 || ! in_array($data->status ?? null, ['ok', 'error'], true) || ! $checkedAt) {
            return ['state' => 'error', 'error' => 'Statusfilen har ugyldig format.'];
        }

        if ($data->status === 'error') {
            return $this->failure($checkedAt, $data->error ?? null);
        }

        if (! is_bool($data->reboot_required ?? null) || ! is_array($data->packages ?? null)) {
            return ['state' => 'error', 'error' => 'Statusfilen mangler pakkedata.'];
        }

        $packages = [];
        foreach ($data->packages as $package) {
            if (! is_string($package->name ?? null) || ! preg_match('/^[A-Za-z0-9.+:-]+$/D', $package->name)
                || ! is_string($package->installed_version ?? null) || ! is_string($package->candidate_version ?? null)
                || ! is_bool($package->held ?? null)) {
                return ['state' => 'error', 'error' => 'Statusfilen inneholder ugyldige pakkedata.'];
            }
            if ($package->installed_version !== $package->candidate_version) {
                $packages[] = [
                    'name' => $package->name,
                    'installed_version' => $package->installed_version,
                    'candidate_version' => $package->candidate_version,
                    'held' => $package->held,
                ];
            }
        }
        usort($packages, fn ($a, $b) => $a['name'] <=> $b['name']);

        return [
            'state' => 'ok',
            'checked_at' => $checkedAt,
            'packages' => $packages,
            'reboot_required' => $data->reboot_required,
            'fingerprint' => hash('sha256', json_encode([$packages, $data->reboot_required])),
        ];
    }

    public function dashboard(): array
    {
        $row = ServerMaintenanceStatus::latest('id')->first();
        if (! $row) return ['state' => 'missing', 'detail' => 'Kontrolloppsettet er ikke registrert ennå.', 'packages' => []];

        $state = $row->state;
        if ($state === 'ok') {
            $state = $this->isStale($row->last_success_at) ? 'stale' : (count($row->packages ?: []) ? 'updates' : 'current');
        }

        return ['state' => $state, 'detail' => $row->last_error, 'checked_at' => $row->checked_at, 'last_success_at' => $row->last_success_at, 'packages' => $row->packages ?: [], 'reboot_required' => $row->reboot_required];
    }

    public function isStale(?Carbon $checkedAt): bool
    {
        return $checkedAt && $checkedAt->lt(now('UTC')->subHours(config('server_maintenance.stale_after_hours')));
    }

    private function timestamp($value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/D', $value)) {
            return null;
        }

        try {
            $checkedAt = Carbon::parse($value);
        } catch (\InvalidArgumentException $exception) {
            return null;
        }

        return $checkedAt->format('Y-m-d\TH:i:s') === substr($value, 0, 19) ? $checkedAt->utc() : null;
    }

    private function failure(Carbon $checkedAt, $message): array
    {
        return [
            'state' => 'error',
            'checked_at' => $checkedAt,
            'error' => is_string($message) && trim($message) !== '' ? mb_substr(trim($message), 0, 1000) : 'Innhentingen feilet.',
        ];
    }

    private function errorFile($path): ?array
    {
        if (! is_string($path) || ! is_file($path) || ! is_readable($path)) {
            return null;
        }
        try {
            // The collector can remove this file after publishing a successful check.
            $contents = @file_get_contents($path);
            if ($contents === false && ! is_file($path)) {
                return null;
            }
            $data = json_decode((string) $contents, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            return ['state' => 'error', 'error' => 'Feilstatusfilen er ugyldig JSON.'];
        }

        $checkedAt = $this->timestamp($data->checked_at ?? null);
        if (($data->schema_version ?? null) !== 1 || ($data->status ?? null) !== 'error' || ! $checkedAt) {
            return ['state' => 'error', 'error' => 'Feilstatusfilen har ugyldig format.'];
        }

        return $this->failure($checkedAt, $data->error ?? null);
    }
}
