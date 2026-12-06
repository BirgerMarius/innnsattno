<?php

namespace Tests\Feature;

use App\Mail\ServerMaintenanceStatusMail;
use App\ServerMaintenanceMailDelivery;
use App\ServerMaintenanceStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        file_put_contents($this->path, '{invalid');
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->assertSame('error', ServerMaintenanceStatus::first()->state);
        Mail::assertSent(ServerMaintenanceStatusMail::class, 1);
    }

    public function testFirstRunWithMissingStatusFileIsControlledWithoutException(): void
    {
        $this->artisan('server-maintenance:process-status')->assertExitCode(0);
        $this->assertSame('missing', ServerMaintenanceStatus::firstOrFail()->state);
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
        $this->assertSame('missing', app(\App\Services\ServerMaintenanceStatusService::class)->dashboard()['state']);
        ServerMaintenanceStatus::create(['state' => 'ok', 'checked_at' => now()->subDays(2), 'last_success_at' => now()->subDays(2), 'packages' => [], 'reboot_required' => false]);
        $this->assertSame('stale', app(\App\Services\ServerMaintenanceStatusService::class)->dashboard()['state']);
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
}
