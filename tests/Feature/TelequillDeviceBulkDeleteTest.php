<?php

declare(strict_types=1);

namespace LibreNMS\Tests\Feature;

use App\Http\Controllers\DeviceBulkDeleteController;
use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LibreNMS\Tests\DBTestCase;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Telequill multi-device delete')]
final class TelequillDeviceBulkDeleteTest extends DBTestCase
{
    use DatabaseTransactions;

    #[TestDox('The Delete Device page lets an admin pick several devices')]
    public function testPageOffersMultipleSelection(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);

        $this->actingAs($admin)->get(route('device.delete'))
            ->assertOk()
            ->assertSee('<select id="device" x-ref="deviceSelect" multiple', false)
            ->assertSee(route('delhost.bulk'), false);
    }

    #[TestDox('An admin deletes several devices in one request and gets a result per device')]
    public function testAdminDeletesSeveralDevices(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);
        $devices = Device::factory()->count(3)->create();
        $kept = Device::factory()->create();
        $ids = $devices->pluck('device_id')->all();

        $response = $this->actingAs($admin)->postJson(route('delhost.bulk'), ['ids' => [...$ids, 999999]]);

        $response->assertOk()
            ->assertJsonCount(4, 'results')
            ->assertJsonFragment(['id' => $ids[0], 'hostname' => $devices[0]->hostname, 'ok' => true, 'message' => 'Removed'])
            ->assertJsonFragment(['id' => 999999, 'hostname' => null, 'ok' => true, 'message' => 'Already removed']);
        $this->assertSame(0, Device::whereIn('device_id', $ids)->count());
        $this->assertModelExists($kept);
    }

    #[TestDox('A batch larger than the server batch size is rejected and nothing is deleted')]
    public function testRejectsOversizedBatch(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);
        $devices = Device::factory()->count(DeviceBulkDeleteController::BATCH + 1)->create();

        $this->actingAs($admin)->postJson(route('delhost.bulk'), ['ids' => $devices->pluck('device_id')->all()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ids');
        $this->assertSame($devices->count(), Device::whereIn('device_id', $devices->pluck('device_id'))->count());
    }

    #[TestDox('A non-admin user cannot delete devices')]
    public function testNonAdminIsRefused(): void
    {
        $user = User::factory()->read()->create(['enabled' => true]);
        $device = Device::factory()->create();

        $this->actingAs($user)->postJson(route('delhost.bulk'), ['ids' => [$device->device_id]])
            ->assertForbidden();
        $this->assertModelExists($device);
    }
}
