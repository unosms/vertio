<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Manhole;
use App\Models\ManholeClosure;
use App\Models\Splitter;
use App\Models\SplitterPort;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerUsernameSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_building_matches_for_customer_username_query(): void
    {
        $building = Building::create([
            'name' => 'Building Search A',
            'customers_count' => 8,
            'lng' => 35.1234,
            'lat' => 34.5678,
        ]);

        $manhole = Manhole::create([
            'name' => 'MH-Search',
            'lng' => 35.1200,
            'lat' => 34.5600,
        ]);

        $closure = ManholeClosure::create([
            'manhole_id' => $manhole->id,
            'building_id' => $building->id,
            'name' => 'BX-FCB-SEARCH-001',
            'type' => 'FCB',
        ]);

        $splitter = Splitter::create([
            'closure_id' => $closure->id,
            'ratio' => '1:16',
            'in_port_label' => 'IN',
        ]);

        SplitterPort::create([
            'splitter_id' => $splitter->id,
            'port_no' => 0,
            'status' => 'input',
        ]);

        SplitterPort::create([
            'splitter_id' => $splitter->id,
            'port_no' => 4,
            'status' => 'used',
            'customer_external_id' => 'F0000000004',
            'customer_name' => 'abdulrahman',
            'customer_username' => 'F0000000004',
            'customer_status' => 'active',
            'customer_assigned_at' => now(),
            'customer_synced_at' => now(),
        ]);

        $response = $this->getJson('/api/search/customer-usernames?query=f0000000004');

        $response->assertStatus(200);
        $results = collect($response->json('results'));
        $hit = $results->firstWhere('customer_username', 'F0000000004');

        $this->assertNotNull($hit);
        $this->assertSame($building->id, data_get($hit, 'building_id'));
        $this->assertSame('Building Search A', data_get($hit, 'building_name'));
    }

    public function test_it_matches_username_case_insensitively(): void
    {
        $building = Building::create([
            'name' => 'Building Search B',
            'customers_count' => 3,
            'lng' => 35.2234,
            'lat' => 34.6678,
        ]);

        $manhole = Manhole::create([
            'name' => 'MH-Search-B',
            'lng' => 35.2200,
            'lat' => 34.6600,
        ]);

        $closure = ManholeClosure::create([
            'manhole_id' => $manhole->id,
            'building_id' => $building->id,
            'name' => 'BX-FCSB-SEARCH-002',
            'type' => 'FCSB',
        ]);

        $splitter = Splitter::create([
            'closure_id' => $closure->id,
            'ratio' => '1:8',
            'in_port_label' => 'IN',
        ]);

        SplitterPort::create([
            'splitter_id' => $splitter->id,
            'port_no' => 1,
            'status' => 'used',
            'customer_username' => 'UserCase001',
        ]);

        $response = $this->getJson('/api/search/customer-usernames?query=usercase');
        $response->assertStatus(200);

        $this->assertNotNull(
            collect($response->json('results'))->firstWhere('building_id', $building->id),
        );
    }
}

