<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\Manhole;
use App\Models\Onu;
use App\Models\OnuPort;
use App\Models\Site;
use App\Services\CableProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnuFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_onu_with_ports_and_exposes_it_in_site_payload(): void
    {
        $site = Site::create([
            'name' => 'Core Site',
            'type' => 'SITE',
            'lng' => 35.1001,
            'lat' => 34.1001,
        ]);

        $response = $this->postJson('/api/sites/' . $site->id . '/onus', [
            'name' => 'ONU-A1',
            'vendor' => 'Nokia',
            'model' => 'G-140W',
            'ports_count' => 2,
        ]);

        $response->assertStatus(201);
        $onuId = (int) $response->json('id');
        $this->assertGreaterThan(0, $onuId);

        $this->assertDatabaseHas('onus', [
            'id' => $onuId,
            'site_id' => $site->id,
            'name' => 'ONU-A1',
        ]);
        $this->assertDatabaseHas('onu_ports', [
            'onu_id' => $onuId,
            'port_number' => 1,
        ]);
        $this->assertDatabaseHas('onu_ports', [
            'onu_id' => $onuId,
            'port_number' => 2,
        ]);

        $siteResponse = $this->getJson('/api/sites/' . $site->id);
        $siteResponse->assertStatus(200);

        $onus = collect($siteResponse->json('onus'));
        $onu = $onus->firstWhere('id', $onuId);
        $this->assertNotNull($onu);
        $this->assertSame('ONU-A1', data_get($onu, 'name'));
        $this->assertCount(2, data_get($onu, 'ports', []));
    }

    public function test_it_allows_fiber_to_onu_port_connection_within_same_site_scope(): void
    {
        $site = Site::create([
            'name' => 'Site-A',
            'type' => 'SITE',
            'lng' => 35.2,
            'lat' => 34.2,
        ]);
        $manhole = Manhole::create([
            'name' => 'MH-A',
            'lng' => 35.201,
            'lat' => 34.201,
        ]);

        $cable = app(CableProvisioner::class)->createCable([
            'name' => 'FEED-A',
            'fiber_count' => 4,
            'tube_count' => 1,
            'cable_type' => 'feeder',
            'a' => ['type' => 'SITE', 'id' => $site->id],
            'b' => ['type' => 'MANHOLE', 'id' => $manhole->id],
        ], [[35.2, 34.2], [35.201, 34.201]]);

        $fiber = $cable->fibers()->orderBy('fiber_no')->firstOrFail();

        $onu = Onu::create([
            'site_id' => $site->id,
            'name' => 'ONU-A',
            'status' => 'active',
        ]);
        $port = OnuPort::create([
            'onu_id' => $onu->id,
            'port_number' => 1,
            'port_role' => 'PON',
            'status' => 'available',
        ]);

        $response = $this->postJson('/api/connections', [
            'a_type' => 'FIBER',
            'a_id' => $fiber->id,
            'b_type' => 'ONU_PORT',
            'b_id' => $port->id,
            'note' => 'ONU uplink',
        ]);

        $response->assertStatus(201);

        $exists = Connection::query()
            ->where(function ($query) use ($fiber, $port) {
                $query->where('a_type', 'FIBER')
                    ->where('a_id', $fiber->id)
                    ->where('b_type', 'ONU_PORT')
                    ->where('b_id', $port->id);
            })
            ->orWhere(function ($query) use ($fiber, $port) {
                $query->where('a_type', 'ONU_PORT')
                    ->where('a_id', $port->id)
                    ->where('b_type', 'FIBER')
                    ->where('b_id', $fiber->id);
            })
            ->exists();

        $this->assertTrue($exists);
    }

    public function test_it_rejects_fiber_to_onu_port_connection_across_different_sites(): void
    {
        $siteA = Site::create([
            'name' => 'Site-A',
            'type' => 'SITE',
            'lng' => 35.3,
            'lat' => 34.3,
        ]);
        $siteB = Site::create([
            'name' => 'Site-B',
            'type' => 'SITE',
            'lng' => 35.4,
            'lat' => 34.4,
        ]);
        $manhole = Manhole::create([
            'name' => 'MH-B',
            'lng' => 35.301,
            'lat' => 34.301,
        ]);

        $cable = app(CableProvisioner::class)->createCable([
            'name' => 'FEED-B',
            'fiber_count' => 4,
            'tube_count' => 1,
            'cable_type' => 'feeder',
            'a' => ['type' => 'SITE', 'id' => $siteA->id],
            'b' => ['type' => 'MANHOLE', 'id' => $manhole->id],
        ], [[35.3, 34.3], [35.301, 34.301]]);
        $fiber = $cable->fibers()->orderBy('fiber_no')->firstOrFail();

        $onu = Onu::create([
            'site_id' => $siteB->id,
            'name' => 'ONU-B',
            'status' => 'active',
        ]);
        $port = OnuPort::create([
            'onu_id' => $onu->id,
            'port_number' => 1,
            'port_role' => 'PON',
            'status' => 'available',
        ]);

        $response = $this->postJson('/api/connections', [
            'a_type' => 'FIBER',
            'a_id' => $fiber->id,
            'b_type' => 'ONU_PORT',
            'b_id' => $port->id,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['a_id']);
    }

    public function test_trace_options_and_trace_result_include_onu_entities(): void
    {
        $site = Site::create([
            'name' => 'Trace Site',
            'type' => 'SITE',
            'lng' => 35.5,
            'lat' => 34.5,
        ]);
        $onu = Onu::create([
            'site_id' => $site->id,
            'name' => 'ONU-Trace',
            'status' => 'active',
        ]);
        $port = OnuPort::create([
            'onu_id' => $onu->id,
            'port_number' => 1,
            'port_role' => 'PON',
            'status' => 'available',
        ]);

        $options = $this->getJson('/api/trace/options');
        $options->assertStatus(200);
        $this->assertNotNull(
            collect($options->json('onus'))->firstWhere('id', $onu->id),
        );
        $this->assertNotNull(
            collect($options->json('onu_ports'))->firstWhere('id', $port->id),
        );

        $trace = $this->getJson('/api/trace?startType=ONU_PORT&startId=' . $port->id . '&direction=downstream&mode=single');
        $trace->assertStatus(200);
        $trace->assertJsonPath('steps.0.kind', 'device_port');
    }
}
