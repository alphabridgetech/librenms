<?php

declare(strict_types=1);

namespace LibreNMS\Tests\Feature;

use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use LibreNMS\Tests\DBTestCase;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\Yaml\Yaml;

#[TestDox('Telequill SSH login on the Add Device page')]
final class TelequillAddDeviceSshTest extends DBTestCase
{
    use DatabaseTransactions;

    private string $ansibleDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ansibleDir = sys_get_temp_dir() . '/telequill-ansible-' . uniqid();
        File::ensureDirectoryExists($this->ansibleDir . '/hosts');
        config(['telequill.ansible_dir' => $this->ansibleDir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->ansibleDir);

        parent::tearDown();
    }

    #[TestDox('The Add Device page has the SSH login fields')]
    public function testPageHasSshFields(): void
    {
        $this->actingAs($this->admin())->get(route('device.add'))
            ->assertOk()
            ->assertSee('id="telequill_ssh_user"', false)
            ->assertSee('id="telequill_ssh_pass"', false);
    }

    #[TestDox('An SSH user without a password is refused before the device is added')]
    public function testUserWithoutPasswordIsRefused(): void
    {
        $this->store('198.51.100.21', ['ssh_user' => 'admin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ssh_pass');

        $this->assertDatabaseMissing('devices', ['hostname' => '198.51.100.21']);
    }

    #[TestDox('A device added with an SSH login gets it saved and an inventory file the Configuration tab can use')]
    public function testSshLoginWritesInventory(): void
    {
        $this->store('198.51.100.22', ['ssh_user' => 'admin', 'ssh_pass' => 'p:a#ss "x"'])->assertOk();

        $device = Device::where('hostname', '198.51.100.22')->firstOrFail();
        $this->assertSame('admin', $device->ssh_user);

        $host = Yaml::parseFile($this->ansibleDir . '/hosts/198.51.100.22.yml')['all']['children']['alphabridge_devices']['hosts']['bridge1'];
        $this->assertSame('admin', $host['ansible_user']);
        $this->assertSame('p:a#ss "x"', $host['ansible_password']);
    }

    #[TestDox('A device added without an SSH login gets no inventory file')]
    public function testNoSshLoginNoInventory(): void
    {
        $this->store('198.51.100.23')->assertOk();

        $this->assertFileDoesNotExist($this->ansibleDir . '/hosts/198.51.100.23.yml');
    }

    private function admin(): User
    {
        return User::factory()->admin()->create(['enabled' => true]);
    }

    private function store(string $hostname, array $extra = []): TestResponse
    {
        return $this->actingAs($this->admin())->postJson(route('device.add.store'), [
            'hostname' => $hostname,
            'poller_group' => 0,
            'polling_methods' => ['icmp' => ['active' => '1', 'secret_mode' => 'default', 'validate' => '0']],
            ...$extra,
        ]);
    }
}
