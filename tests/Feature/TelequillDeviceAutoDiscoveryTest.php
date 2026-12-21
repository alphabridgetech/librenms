<?php

declare(strict_types=1);

namespace LibreNMS\Tests\Feature;

use App\Facades\LibrenmsConfig;
use App\Http\Controllers\Telequill\DeviceAutoDiscoveryController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LibreNMS\Tests\DBTestCase;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Telequill Devices > Auto Discovery')]
final class TelequillDeviceAutoDiscoveryTest extends DBTestCase
{
    use DatabaseTransactions;

    #[TestDox('An admin gets the page, which scans through the Auto Discovery endpoint and not the first run')]
    public function testAdminSeesPage(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);

        $this->actingAs($admin)->get(route('telequill.auto-discovery'))
            ->assertOk()
            ->assertSee('telequillAutoDiscovery(', false)
            ->assertDontSee(route('first-run.finish'), false);
    }

    #[TestDox('A network that is not in CIDR notation is refused before any scan')]
    public function testRejectsInvalidNetwork(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);

        $this->actingAs($admin)->postJson(route('telequill.auto-discovery.scan'), ['networks' => ['300.1.1.1/24']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('networks.0');
    }

    #[TestDox('The scanned networks do not replace the nets setting')]
    public function testScanDoesNotSaveNets(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);
        LibrenmsConfig::persist('nets', ['10.0.0.0/24']);

        // too large to scan, so the request ends before any address is probed
        $this->actingAs($admin)->postJson(route('telequill.auto-discovery.scan'), ['networks' => ['10.1.0.0/16']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('networks');

        LibrenmsConfig::reload();
        $this->assertSame(['10.0.0.0/24'], LibrenmsConfig::get('nets'));
    }

    #[TestDox('Adding refuses an SNMP credential that is not a default one, so nothing is added with it')]
    public function testAddRefusesOtherCredential(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);
        LibrenmsConfig::persist('snmp.default_credentials', []);

        $this->actingAs($admin)->postJson(route('telequill.auto-discovery.add'), ['hosts' => [['ip' => '192.0.2.10', 'secret_id' => 5, 'snmp_version' => 'v2c']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('hosts.0.secret_id');
        $this->assertDatabaseMissing('devices', ['hostname' => '192.0.2.10']);
    }

    #[TestDox('Adding takes at most one batch of hosts per request')]
    public function testAddRejectsOversizedBatch(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);
        $hosts = array_map(fn (int $last): array => ['ip' => "192.0.2.$last"], range(1, DeviceAutoDiscoveryController::ADD_BATCH + 1));

        $this->actingAs($admin)->postJson(route('telequill.auto-discovery.add'), ['hosts' => $hosts])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('hosts');
    }

    #[TestDox('An SSH password without a user is refused before any host is added')]
    public function testAddRefusesHalfSshLogin(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);

        $this->actingAs($admin)->postJson(route('telequill.auto-discovery.add'), ['hosts' => [['ip' => '192.0.2.10', 'pingable' => true]], 'ssh_pass' => 'secret'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ssh_user');
        $this->assertDatabaseMissing('devices', ['hostname' => '192.0.2.10']);
    }

    #[TestDox('A read-only user cannot open the page, scan or add')]
    public function testReadOnlyUserIsRefused(): void
    {
        $user = User::factory()->read()->create(['enabled' => true]);

        $this->actingAs($user)->get(route('telequill.auto-discovery'))->assertForbidden();
        $this->actingAs($user)->postJson(route('telequill.auto-discovery.scan'), ['networks' => ['192.0.2.0/30']])->assertForbidden();
        $this->actingAs($user)->postJson(route('telequill.auto-discovery.add'), ['hosts' => [['ip' => '192.0.2.10']]])->assertForbidden();
    }
}
