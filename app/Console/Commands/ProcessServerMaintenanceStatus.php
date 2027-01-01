<?php

namespace App\Console\Commands;

use App\Mail\ServerMaintenanceStatusMail;
use App\ServerMaintenanceMailDelivery;
use App\ServerMaintenanceStatus;
use App\Services\ServerMaintenanceStatusService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ProcessServerMaintenanceStatus extends Command
{
    protected $signature = 'server-maintenance:process-status';
    protected $description = 'Leser den root-publiserte APT-statusen og sender dedupliserte driftsvarsler';

    public function handle(ServerMaintenanceStatusService $reader): int
    {
        $lock = Cache::lock('server-maintenance:process-status', 300);
        if (! $lock->get()) {
            return self::SUCCESS;
        }

        try {
            $input = $reader->readFile();
            [$row, $weeklyDelivery] = DB::transaction(fn () => $this->recordStatus($input, $reader));
            $this->deliver($row, $weeklyDelivery);

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    private function recordStatus(array $input, ServerMaintenanceStatusService $reader): array
    {
        $row = ServerMaintenanceStatus::latest('id')->first() ?? new ServerMaintenanceStatus();
        $wasUnavailable = $row->exists && $row->state !== 'ok';
        $isHealthy = $input['state'] === 'ok';
        $success = $isHealthy ? $input : ($input['last_success'] ?? null);
        if ($success && (! $row->last_success_at || $success['checked_at']->gte($row->last_success_at))) {
            $row->last_success_at = $success['checked_at'];
            // MySQL can return JSON object keys in a different order from the file.
            if ($row->fingerprint !== $success['fingerprint']) {
                $row->fill([
                    'packages' => $success['packages'],
                    'reboot_required' => $success['reboot_required'],
                    'fingerprint' => $success['fingerprint'],
                ]);
            }
        }

        $error = $input['error'] ?? null;
        $sameFailure = $wasUnavailable && $row->state === $input['state'] && $row->last_error === $error;
        $checkedAt = $input['checked_at'] ?? ($sameFailure ? $row->checked_at : null) ?? now('UTC');
        $hadSentError = $wasUnavailable && $row->error_alert_sent;
        $row->fill([
            'state' => $input['state'],
            'checked_at' => $isHealthy ? $row->last_success_at : $checkedAt,
            'last_error' => $error,
            'error_alert_sent' => ! $isHealthy && $hadSentError,
        ]);
        if ($row->isDirty()) {
            $row->save();
        }

        if (! $isHealthy) {
            if (! $wasUnavailable) {
                $this->queue('error:'.$checkedAt->format('YmdHis'), 'error', [
                    'error' => $error,
                    'last_success_at' => $row->last_success_at?->timezone('Europe/Oslo')->format('d.m.Y H:i'),
                ]);
            }

            return [$row, null];
        }

        $payload = [
            'packages' => $row->packages,
            'last_success_at' => $row->last_success_at->timezone('Europe/Oslo')->format('d.m.Y H:i'),
            'reboot_required' => $row->reboot_required,
            'fingerprint' => $row->fingerprint,
        ];
        if ($hadSentError) {
            $this->queue('recovered:'.$row->last_success_at->format('YmdHis'), 'recovered', $payload);
        }

        $weekStart = now('Europe/Oslo')->startOfWeek();
        $weeklyDelivery = null;
        if ($row->packages !== [] && $row->last_success_at->gte($weekStart)
            && $row->last_success_at->lte(now()) && ! $reader->isStale($row->last_success_at)) {
            $weeklyDelivery = ServerMaintenanceMailDelivery::firstOrCreate(
                ['delivery_key' => 'weekly:'.$weekStart->toDateString()],
                ['kind' => 'update', 'payload' => $payload]
            );
            if (! $weeklyDelivery->sent_at && $weeklyDelivery->payload != $payload) {
                $weeklyDelivery->update(['payload' => $payload]);
            }
        }

        return [$row, $weeklyDelivery];
    }

    private function queue(string $key, string $kind, array $payload): void
    {
        ServerMaintenanceMailDelivery::firstOrCreate(['delivery_key' => $key], ['kind' => $kind, 'payload' => $payload]);
    }

    private function deliver(ServerMaintenanceStatus $row, ?ServerMaintenanceMailDelivery $weeklyDelivery): void
    {
        if (! config('server_maintenance.enabled')) {
            return;
        }

        $errorId = null;
        if ($row->state !== 'ok' && ! $row->error_alert_sent) {
            $errorId = ServerMaintenanceMailDelivery::where('kind', 'error')->latest('id')->value('id');
        }
        $deliveries = ServerMaintenanceMailDelivery::whereNull('sent_at')->where(function ($query) use ($weeklyDelivery, $errorId) {
            $query->where('kind', 'recovered');
            if ($errorId) $query->orWhere('id', $errorId);
            if ($weeklyDelivery) $query->orWhere('id', $weeklyDelivery->id);
        })->orderBy('id')->get();

        if ($deliveries->isEmpty()) {
            return;
        }

        $recipient = config('server_maintenance.recipient');
        if (! is_string($recipient) || trim($recipient) === '') {
            if (Cache::add('server-maintenance:missing-mail-recipient', true, now()->addDay())) {
                Log::warning('Mangler mottaker for e-post om servervedlikehold.');
            }

            return;
        }

        foreach ($deliveries as $delivery) {
            // Polling can run every five minutes, but mail transport failures retry daily.
            $lastAttempt = $delivery->last_attempt_at;
            if ($lastAttempt && ($lastAttempt->isSameDay(now('Europe/Oslo'))
                || ($delivery->kind === 'update' && $row->last_success_at->lte($lastAttempt)))) {
                continue;
            }

            $delivery->increment('attempts', 1, ['last_attempt_at' => now(), 'last_error' => null]);
            try {
                Mail::to($recipient)->send(new ServerMaintenanceStatusMail($delivery->kind, $delivery->payload));
            } catch (\Throwable $exception) {
                $delivery->update(['last_error' => mb_substr($exception->getMessage(), 0, 2000)]);
                Log::warning('Kunne ikke sende varsel om servervedlikehold.', ['delivery' => $delivery->id, 'exception' => get_class($exception)]);

                continue;
            }

            DB::transaction(function () use ($delivery, $row) {
                $delivery->update(['sent_at' => now(), 'last_error' => null]);
                if ($delivery->kind === 'error') {
                    $row->update(['error_alert_sent' => true]);
                }
            });
        }
    }
}
