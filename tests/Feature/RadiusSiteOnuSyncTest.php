<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\Onu;
use App\Models\OnuPort;
use App\Models\Olt;
use App\Models\OltBoard;
use App\Models\OltPort;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RadiusSiteOnuSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_radius_site_onus_endpoint_lists_onus_and_olt_ports(): void
    {
        [$site, $oltPort, $onu, $onuPort] = $this->seedSiteWithOltAndOnu();

        Connection::create([
            'a_type' => 'OLT_PORT',
            'a_id' => $oltPort->id,
            'b_type' => 'ONU_PORT',
            'b_id' => $onuPort->id,
            'note' => 'Existing attach',
        ]);

        $response = $this->getJson('/api/radius/site-onus');
        $response->assertStatus(200);

        $siteNode = collect($response->json('sites'))->firstWhere('id', $site->id);
        $this->assertNotNull($siteNode);

        $onuNode = collect(data_get($siteNode, 'onus', []))->firstWhere('id', $onu->id);
        $this->assertNotNull($onuNode);
        $this->assertSame('SN-ONU-01', data_get($onuNode, 'serial_number'));
        $this->assertSame($oltPort->id, data_get($onuNode, 'attached.olt_port_id'));

        $oltPortNode = collect(data_get($siteNode, 'olt_ports', []))->firstWhere('id', $oltPort->id);
        $this->assertNotNull($oltPortNode);
        $this->assertSame('10.0.0.10', data_get($oltPortNode, 'olt.mgmt_ip'));
        $this->assertSame(1, data_get($oltPortNode, 'slot_number'));
        $this->assertSame(8, data_get($oltPortNode, 'port_number'));
    }

    public function test_it_attaches_onu_port_to_olt_port_via_radius_callback(): void
    {
        [, $oltPort, $onu, $onuPort] = $this->seedSiteWithOltAndOnu();

        $response = $this->postJson('/api/radius/site-onu-attachments', [
            'assignments' => [[
                'action' => 'attach',
                'site_id' => $onu->site_id,
                'onu_id' => $onu->id,
                'onu_port_number' => 1,
                'olt_mgmt_ip' => '10.0.0.10',
                'frame_number' => 1,
                'port_number' => 8,
                'onu_serial_number' => 'SN-CALLBACK-1001',
                'note' => 'Provisioned from Radius',
            ]],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('updated', 1)
            ->assertJsonPath('results.0.action', 'attach')
            ->assertJsonPath('results.0.onu_id', $onu->id)
            ->assertJsonPath('results.0.onu_port_id', $onuPort->id)
            ->assertJsonPath('results.0.olt_port_id', $oltPort->id)
            ->assertJsonPath('results.0.serial_number', 'SN-CALLBACK-1001');

        $this->assertDatabaseHas('connections', [
            'a_type' => 'OLT_PORT',
            'a_id' => $oltPort->id,
            'b_type' => 'ONU_PORT',
            'b_id' => $onuPort->id,
        ]);

        $this->assertDatabaseHas('onus', [
            'id' => $onu->id,
            'serial_number' => 'SN-CALLBACK-1001',
        ]);
    }

    public function test_it_detaches_onu_port_from_olt_port_via_radius_callback(): void
    {
        [, $oltPort, $onu, $onuPort] = $this->seedSiteWithOltAndOnu();

        Connection::create([
            'a_type' => 'OLT_PORT',
            'a_id' => $oltPort->id,
            'b_type' => 'ONU_PORT',
            'b_id' => $onuPort->id,
            'note' => 'Pre-attached',
        ]);

        $response = $this->postJson('/api/radius/site-onu-attachments', [
            'assignments' => [[
                'action' => 'detach',
                'onu_id' => $onu->id,
                'onu_port_id' => $onuPort->id,
            ]],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('updated', 1)
            ->assertJsonPath('results.0.action', 'detach')
            ->assertJsonPath('results.0.detached_connections', 1);

        $this->assertDatabaseMissing('connections', [
            'a_type' => 'OLT_PORT',
            'a_id' => $oltPort->id,
            'b_type' => 'ONU_PORT',
            'b_id' => $onuPort->id,
        ]);
    }

    private function seedSiteWithOltAndOnu(): array
    {
        $site = Site::create([
            'name' => 'Site R-1',
            'type' => 'SITE',
            'lng' => 35.9,
            'lat' => 34.9,
        ]);

        $olt = Olt::create([
            'site_id' => $site->id,
            'name' => 'OLT-R-1',
            'vendor' => 'Huawei',
            'model' => 'MA5608T',
            'mgmt_ip' => '10.0.0.10',
            'status' => 'active',
        ]);

        $board = OltBoard::create([
            'olt_id' => $olt->id,
            'slot_number' => 1,
            'board_type' => 'PON',
            'status' => 'active',
        ]);

        $oltPort = OltPort::create([
            'olt_board_id' => $board->id,
            'port_number' => 8,
            'port_role' => 'PON',
            'status' => 'available',
        ]);

        $onu = Onu::create([
            'site_id' => $site->id,
            'name' => 'ONU-R-1',
            'vendor' => 'Huawei',
            'model' => 'HG8245Q',
            'serial_number' => 'SN-ONU-01',
            'status' => 'active',
        ]);

        $onuPort = OnuPort::create([
            'onu_id' => $onu->id,
            'port_number' => 1,
            'port_role' => 'PON',
            'status' => 'available',
        ]);

        return [$site, $oltPort, $onu, $onuPort];
    }
}
