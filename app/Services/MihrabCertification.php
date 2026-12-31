<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

final class MihrabCertification
{
    private const URL = 'https://raw.githubusercontent.com/MihrabHQ/mihrab-methods/main/certification.json';

    private function key(): string
    {
        return 'mihrab.norway.'.config('prayer_reserve.manifest');
    }

    public function status(): array
    {
        return Cache::get($this->key(), []) + [
            'attempt' => null, 'success' => null, 'checkedAt' => null, 'error' => null, 'changed' => [],
        ];
    }

    /** Only the scheduler and explicit CLI checks contact GitHub. */
    public function check(bool $force): array
    {
        $status = $this->status();
        $interval = $status['error'] ? 86400 : 7 * 86400;
        if (! $force && $status['attempt'] > now()->timestamp - $interval) {
            return $status;
        }

        $status['attempt'] = now()->timestamp;
        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(12)->get(self::URL);
            if (! $response->ok() || strlen($response->body()) > 524288) {
                throw new \UnexpectedValueException();
            }
            $data = json_decode($response->body(), true, 16, JSON_THROW_ON_ERROR);
            $norway = $data['norway'] ?? null;
            $date = $norway['checkedAt'] ?? null;
            if (! is_string($date) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
                || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                throw new \UnexpectedValueException();
            }
            $status['checkedAt'] = $date;
            $status['changed'] = $this->changes(config('prayer_reserve.norway'), $norway);
            $status['error'] = $status['changed']
                ? 'Endret Mihrab-verifikasjon for Norge · '.implode(', ', $status['changed']) : null;
            if (! $status['error']) {
                $status['success'] = $status['attempt'];
            }
        } catch (Throwable $e) {
            // Keep the previous checked values, including unresolved differences.
            $status['error'] = 'Kunne ikke kontrollere Mihrab certification.json.';
        }

        Cache::forever($this->key(), $status);

        return $status;
    }

    private function changes(array $expected, array $actual, string $prefix = ''): array
    {
        $changed = [];
        foreach ($expected as $field => $value) {
            $other = $actual[$field] ?? null;
            if (is_array($value) && is_array($other) && ($field !== 'checks' || count($other) === 1)) {
                $changed = array_merge($changed, $this->changes($value, $other, $prefix.$field.'.'));
            } elseif ($other !== $value) {
                $changed[] = $prefix.$field;
            }
        }

        return $changed;
    }
}
