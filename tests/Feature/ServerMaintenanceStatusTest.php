<?php

namespace Tests\Feature;

use App\Mail\ServerMaintenanceStatusMail;
use App\ServerMaintenanceMailDelivery;
use App\ServerMaintenanceStatus;
use App\Services\ServerMaintenanceStatusService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ServerMaintenanceStatusTest extends TestCase
{
    use RefreshDatabase;

    private string $path;
    private string $errorPath;

    protected function setUp(): void
    {
        parent::setUp();
        \Carbon\Carbon::setTestNow('2026-11-23 05:10:00 Europe/Oslo');
        $this->path = storage_path('framework/testing/server-maintenance-'.uniqid().'.json');
        $this->errorPath = storage_path('framework/testing/server-maintenance-error-'.uniqid().'.json');
        config(['server_maintenance.status_path' => $this->path, 'server_maintenance.error_path' => $this->errorPath, 'server_maintenance.enabled' => true, 'server_maintenance.recipient' => 'drift@example.test']);
        Mail::fake();
    }

    protected function tearDown(): void { @unlink($this->path); @unlink($this->errorPath); \Carbon\Carbon::setTestNow(); parent::tearDown(); }

    public function testUpdatesHeldPackagesAndDeduplicatedMailAreRecorded(): void
    {
        $this->write(['status' => 'ok', 'packages' => [['name' => 'nginx', 'installed_version' => '1.0', 'candidate_version' => '1.1', 'held' => true]], 'reboot_required' => true]);
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        Mail::assertSent(ServerMaintenanceStatusMail::class, 1);
        $this->assertSame('ok', ServerMaintenanceStatus::first()->state);
        $this->assertTrue(ServerMaintenanceStatus::first()->reboot_required);
        $this->assertTrue(ServerMaintenanceStatus::first()->packages[0]['held']);
    }

    public function testNoUpdatesDoesNotSendMailAndInvalidJsonIsControlError(): void
    {
        $this->write(['status' => 'ok', 'packages' => [], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        Mail::assertNothingSent();
        $this->withSession(['admin_authenticated' => true])->get('/adm')->assertOk()
            ->assertSee('0 oppdateringer er tilgjengelige ved siste vellykkede kontroll.');
        file_put_contents($this->path, '{invalid');
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->assertSame('error', ServerMaintenanceStatus::first()->state);
        Mail::assertSent(ServerMaintenanceStatusMail::class, 1);
    }

    public function testFirstRunWithMissingStatusFileIsControlledWithoutException(): void
    {
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->assertSame('missing', ServerMaintenanceStatus::firstOrFail()->state);
        Carbon::setTestNow('2026-11-23 05:15:00 Europe/Oslo');
        $this->assertNoDatabaseWritesOnPoll();
        Mail::assertSent(ServerMaintenanceStatusMail::class, 1);
        $this->withSession(['admin_authenticated' => true])->get('/adm')->assertOk()
            ->assertSee('Kontrolloppsettet mangler eller er ikke aktivert.');
    }

    public function testInvalidErrorStatusFileAlongsideValidStatusIsControlled(): void
    {
        $this->write(['status' => 'ok', 'packages' => [], 'reboot_required' => false]);
        file_put_contents($this->errorPath, '{invalid');
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->assertSame('error', ServerMaintenanceStatus::firstOrFail()->state);
        $this->assertSame('Feilstatusfilen er ugyldig JSON.', ServerMaintenanceStatus::firstOrFail()->last_error);
    }

    public function testAdminRendersFirstErrorStatusWithoutLastSuccessAt(): void
    {
        $this->write(['status' => 'error', 'error' => 'APT failed']);
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->assertNull(ServerMaintenanceStatus::firstOrFail()->last_success_at);
        $this->withSession(['admin_authenticated' => true])->get('/adm')->assertOk()
            ->assertSee('Kontrollen feilet. Dette betyr ikke at serveren er oppdatert.');
    }

    public function testAdminRendersAfterSuccessfulStatusWithPackages(): void
    {
        $this->write(['status' => 'ok', 'packages' => [['name' => 'nginx', 'installed_version' => '1.0', 'candidate_version' => '1.1', 'held' => false]], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->withSession(['admin_authenticated' => true])->get('/adm')->assertOk()
            ->assertSee('Tilgjengelige pakkeoppdateringer')
            ->assertSee('Vis pakkeliste (1)');
    }

    public function testErrorKeepsLastGoodPackagesAndRecoveryIsSent(): void
    {
        $this->write(['status' => 'ok', 'packages' => [['name' => 'php8.3', 'installed_version' => '8.3.36', 'candidate_version' => '8.3.37', 'held' => false]], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status');
        $this->write(['status' => 'error', 'error' => 'APT failed']);
        $this->artisan('server-maintenance:process-status');
        $this->assertCount(1, ServerMaintenanceStatus::first()->packages);
        $this->write(['status' => 'ok', 'packages' => [], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status');
        Mail::assertSent(ServerMaintenanceStatusMail::class, fn ($mail) => $mail->kind === 'recovered');
    }

    public function testFailedMailRemainsRetryable(): void
    {
        config(['server_maintenance.recipient' => '']);
        $this->write(['status' => 'ok', 'packages' => [['name' => 'nginx', 'installed_version' => '1', 'candidate_version' => '2', 'held' => false]], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status');
        $this->assertNull(ServerMaintenanceMailDelivery::first()->sent_at);
        config(['server_maintenance.recipient' => 'drift@example.test']);
        $this->artisan('server-maintenance:process-status');
        $this->assertNotNull(ServerMaintenanceMailDelivery::first()->fresh()->sent_at);
    }

    public function testDashboardSeparatesMissingAndStaleStatus(): void
    {
        Carbon::setTestNow('2027-03-28T06:00:00Z');
        $reader = app(ServerMaintenanceStatusService::class);
        $this->assertSame('missing', $reader->dashboard()['state']);
        $this->write(['status' => 'ok', 'checked_at' => '2027-03-27T00:00:00Z', 'packages' => [$this->package()], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->assertSame('updates', $reader->dashboard()['state']);
        Carbon::setTestNow('2027-03-28T06:05:00Z');
        $this->assertNoDatabaseWritesOnPoll();
        $this->assertSame('stale', $reader->dashboard()['state']);
        $this->assertSame([$this->package()], $reader->dashboard()['packages']);
    }

    public function testDelayedCollectionImportsOnTheNextScheduledPoll(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'server-maintenance:process-status'));
        $this->assertNotNull($event);
        $this->assertSame('UTC', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(5, $event->expiresAt);

        Carbon::setTestNow('2026-11-23T04:45:00Z');
        $this->write(['status' => 'ok', 'checked_at' => '2026-11-22T04:50:00Z', 'packages' => [], 'reboot_required' => false]);
        $this->assertTrue($event->isDue($this->app));
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->assertSame('2026-11-22T04:50:00+00:00', ServerMaintenanceStatus::firstOrFail()->checked_at->toIso8601String());

        Carbon::setTestNow('2026-11-23T04:55:00Z');
        $this->assertTrue($event->isDue($this->app));
        $this->assertNoDatabaseWritesOnPoll();

        Carbon::setTestNow('2026-11-23T04:58:00Z');
        $this->assertFalse($event->isDue($this->app));
        $this->write(['status' => 'ok', 'checked_at' => '2026-11-23T04:53:00Z', 'packages' => [$this->package()], 'reboot_required' => true]);
        Carbon::setTestNow('2026-11-23T05:00:00Z');
        $this->assertTrue($event->isDue($this->app));
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->assertSame('2026-11-23T04:53:00+00:00', ServerMaintenanceStatus::firstOrFail()->checked_at->toIso8601String());
        Mail::assertSent(ServerMaintenanceStatusMail::class, 1);
    }

    public function testPollAfterRestartImportsNewStateWithChangedRebootRequirementWithoutResendingWeeklyMail(): void
    {
        $this->write(['status' => 'ok', 'packages' => [$this->package()], 'reboot_required' => true]);
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $fingerprint = ServerMaintenanceStatus::firstOrFail()->fingerprint;

        Carbon::setTestNow('2026-11-24T08:06:00Z');
        $lock = Cache::lock('server-maintenance:process-status', 300);
        $this->assertTrue($lock->get());
        $this->write(['status' => 'ok', 'packages' => [$this->package()], 'reboot_required' => false]);
        $this->assertNoDatabaseWritesOnPoll();
        $this->assertTrue(ServerMaintenanceStatus::firstOrFail()->reboot_required);

        // Simulate restarting with a fresh scheduler cache and persistent files/database.
        Cache::forgetDriver();
        Carbon::setTestNow('2026-11-24T08:10:00Z');
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $row = ServerMaintenanceStatus::firstOrFail();
        $this->assertFalse($row->reboot_required);
        $this->assertNotSame($fingerprint, $row->fingerprint);
        Carbon::setTestNow('2026-11-24T08:15:00Z');
        $this->assertNoDatabaseWritesOnPoll();
        Mail::assertSent(ServerMaintenanceStatusMail::class, 1);
        $this->assertSame(1, ServerMaintenanceMailDelivery::firstOrFail()->attempts);
    }

    public function testNewerErrorKeepsLastValidSnapshotEvenIfItHasNotBeenImported(): void
    {
        $this->write(['status' => 'ok', 'checked_at' => '2026-11-23T04:45:00Z', 'packages' => [$this->package()], 'reboot_required' => true]);
        Carbon::setTestNow('2026-11-24T05:00:00Z');
        $this->writeError('2026-11-24T04:50:00Z');
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $row = ServerMaintenanceStatus::firstOrFail();
        $this->assertSame('error', $row->state);
        $this->assertSame('2026-11-23T04:45:00+00:00', $row->last_success_at->toIso8601String());
        $this->assertSame([$this->package()], $row->packages);
        $this->assertTrue($row->reboot_required);
        Carbon::setTestNow('2026-11-24T05:05:00Z');
        $this->assertNoDatabaseWritesOnPoll();
        $this->writeError('2026-11-24T05:05:00Z');
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        Mail::assertSent(ServerMaintenanceStatusMail::class, 1);
        Mail::assertSent(ServerMaintenanceStatusMail::class, fn ($mail) => $mail->kind === 'error');

        Carbon::setTestNow('2026-11-24T05:10:00Z');
        $this->write(['status' => 'ok', 'packages' => [], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->assertSame('current', app(ServerMaintenanceStatusService::class)->dashboard()['state']);
        $this->assertNoDatabaseWritesOnPoll();
        Mail::assertSent(ServerMaintenanceStatusMail::class, 2);
        Mail::assertSent(ServerMaintenanceStatusMail::class, fn ($mail) => $mail->kind === 'recovered');
    }

    /** @dataProvider osloTimestamps */
    public function testAdminDisplaysCollectorTimestampsInNorwegianTime(string $utc, string $local): void
    {
        Carbon::setTestNow($utc);
        $this->write(['status' => 'ok', 'checked_at' => $utc, 'packages' => [], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->assertSame($utc, ServerMaintenanceStatus::firstOrFail()->checked_at->format('Y-m-d\TH:i:s\Z'));
        $this->withSession(['admin_authenticated' => true])->get('/adm')->assertOk()
            ->assertSee('Sist kontrollert: '.$local)
            ->assertSee('Sist vellykket: '.$local);
    }

    public static function osloTimestamps(): array
    {
        return [
            'vintertid' => ['2027-01-01T04:45:00Z', '01.01.2027 05:45 CET'],
            'sommertid' => ['2027-07-01T04:45:00Z', '01.07.2027 06:45 CEST'],
            'før klokken stilles tilbake' => ['2027-10-31T00:45:00Z', '31.10.2027 02:45 CEST'],
            'etter at klokken er stilt tilbake' => ['2027-10-31T01:45:00Z', '31.10.2027 02:45 CET'],
        ];
    }

    public function testMailTransportFailureRetriesOnTheNextDayWithCurrentPackages(): void
    {
        $this->write(['status' => 'ok', 'packages' => [$this->package()], 'reboot_required' => false]);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Midlertidig SMTP-feil'));
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $delivery = ServerMaintenanceMailDelivery::firstOrFail();
        $this->assertSame(1, $delivery->attempts);
        $this->assertNull($delivery->sent_at);

        Mail::fake();
        Carbon::setTestNow('2026-11-23T04:15:00Z');
        $this->assertNoDatabaseWritesOnPoll();
        Carbon::setTestNow('2026-11-24T00:00:00Z');
        $this->assertNoDatabaseWritesOnPoll();
        Mail::assertNothingSent();
        Carbon::setTestNow('2026-11-24T05:10:00Z');
        $this->write(['status' => 'ok', 'packages' => [$this->package('3')], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->assertNoDatabaseWritesOnPoll();
        $this->assertSame(2, $delivery->fresh()->attempts);
        Mail::assertSent(ServerMaintenanceStatusMail::class, 1);
        Mail::assertSent(ServerMaintenanceStatusMail::class, fn ($mail) => $mail->payload['packages'] === [$this->package('3')]);
    }

    public function testJsonKeyOrderInStoredRowsDoesNotCauseWritesOnPoll(): void
    {
        config(['server_maintenance.enabled' => false]);
        $this->write(['status' => 'ok', 'packages' => [$this->package()], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $status = ServerMaintenanceStatus::firstOrFail();
        $packages = [array_reverse($this->package(), true)];
        $status->update(['packages' => $packages]);
        $delivery = ServerMaintenanceMailDelivery::firstOrFail();
        $payload = array_reverse($delivery->payload, true);
        $payload['packages'] = $packages;
        $delivery->update(['payload' => $payload]);

        Carbon::setTestNow('2026-11-23T04:15:00Z');
        $this->assertNoDatabaseWritesOnPoll();
    }

    public function testWeeklyMailIgnoresChangesAndRepeatedRunsUntilNextWeek(): void
    {
        $package = ['name' => 'nginx', 'installed_version' => '1', 'candidate_version' => '2', 'held' => false];
        $this->write(['status' => 'ok', 'packages' => [$package], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status');
        $this->artisan('server-maintenance:process-status');
        \Carbon\Carbon::setTestNow('2026-11-25 05:10:00 Europe/Oslo');
        $package['candidate_version'] = '3';
        $this->write(['status' => 'ok', 'packages' => [$package], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status');
        Mail::assertSent(ServerMaintenanceStatusMail::class, 1);
        $this->assertSame('3', ServerMaintenanceStatus::first()->packages[0]['candidate_version']);
        \Carbon\Carbon::setTestNow('2026-11-30 05:10:00 Europe/Oslo');
        $this->write(['status' => 'ok', 'packages' => [$package], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status');
        Mail::assertSent(ServerMaintenanceStatusMail::class, 2);
    }

    public function testRetryUsesFreshPackagesAndNeverSendsOldPendingAlerts(): void
    {
        ServerMaintenanceMailDelivery::create(['delivery_key' => 'update:old', 'kind' => 'update', 'payload' => []]);
        ServerMaintenanceMailDelivery::create(['delivery_key' => 'reminder:old', 'kind' => 'reminder', 'payload' => []]);
        config(['server_maintenance.recipient' => '']);
        $package = ['name' => 'nginx', 'installed_version' => '1', 'candidate_version' => '2', 'held' => false];
        $this->write(['status' => 'ok', 'packages' => [$package], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status');
        \Carbon\Carbon::setTestNow('2026-11-24 05:10:00 Europe/Oslo');
        config(['server_maintenance.recipient' => 'drift@example.test']);
        $package['candidate_version'] = '3';
        $this->write(['status' => 'ok', 'packages' => [$package], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status');
        Mail::assertSent(ServerMaintenanceStatusMail::class, 1);
        Mail::assertSent(ServerMaintenanceStatusMail::class, fn ($mail) => $mail->payload['packages'][0]['candidate_version'] === '3');
        $this->assertSame(2, ServerMaintenanceMailDelivery::whereIn('delivery_key', ['update:old', 'reminder:old'])->whereNull('sent_at')->count());
    }

    public function testFailedMondayControlRetriesAfterRecoveryAndEmptyListCancelsPendingAttempt(): void
    {
        $this->write(['status' => 'error', 'error' => 'APT failed']);
        $this->artisan('server-maintenance:process-status');
        \Carbon\Carbon::setTestNow('2026-11-24 05:10:00 Europe/Oslo');
        $package = ['name' => 'nginx', 'installed_version' => '1', 'candidate_version' => '2', 'held' => false];
        config(['server_maintenance.recipient' => '']);
        $this->write(['status' => 'ok', 'packages' => [$package], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status');
        config(['server_maintenance.recipient' => 'drift@example.test']);
        $this->write(['status' => 'ok', 'packages' => [], 'reboot_required' => false]);
        $this->artisan('server-maintenance:process-status');
        Mail::assertSent(ServerMaintenanceStatusMail::class, fn ($mail) => $mail->kind === 'error');
        Mail::assertSent(ServerMaintenanceStatusMail::class, fn ($mail) => $mail->kind === 'recovered');
        Mail::assertNotSent(ServerMaintenanceStatusMail::class, fn ($mail) => $mail->kind === 'update');
    }

    private function write(array $data): void
    {
        $data += ['schema_version' => 1, 'checked_at' => now()->toIso8601String()];
        file_put_contents($this->path, json_encode($data));
    }

    private function package(string $candidate = '2'): array
    {
        return ['name' => 'nginx', 'installed_version' => '1', 'candidate_version' => $candidate, 'held' => false];
    }

    private function writeError(string $checkedAt): void
    {
        file_put_contents($this->errorPath, json_encode([
            'schema_version' => 1, 'status' => 'error', 'checked_at' => $checkedAt, 'error' => 'APT failed',
        ]));
    }

    private function assertNoDatabaseWritesOnPoll(): void
    {
        DB::enableQueryLog();
        try {
            $this->artisan('server-maintenance:process-status')->assertExitCode(0);
            $this->assertSame([], array_values(array_filter(DB::getQueryLog(), fn ($query) => preg_match('/^(insert|update|delete)\b/i', $query['query']))));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
