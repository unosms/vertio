<?php

namespace Tests\Feature;

use App\Models\Manhole;
use App\Models\ManholeClosure;
use App\Models\Site;
use App\Models\Splitter;
use App\Models\SplitterPort;
use App\Services\CableProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SplitterInputStrengthTest extends TestCase
{
    use RefreshDatabase;

    public function test_connecting_input_fiber_can_set_output_strengths(): void
    {
        $site = Site::create([
            'name' => 'Strength Site',
            'type' => 'SITE',
            'lng' => 35.0,
            'lat' => 34.0,
        ]);

        $manhole = Manhole::create([
            'name' => 'Strength Manhole',
            'lng' => 35.01,
            'lat' => 34.01,
        ]);

        $closure = ManholeClosure::create([
            'manhole_id' => $manhole->id,
            'name' => 'Strength Box',
            'type' => 'FCSB',
        ]);

        $splitter = Splitter::create([
            'closure_id' => $closure->id,
            'ratio' => '1:2',
            'in_port_label' => 'IN',
        ]);

        $input = SplitterPort::create([
            'splitter_id' => $splitter->id,
            'port_no' => 0,
            'status' => 'input',
        ]);
        $outputOne = SplitterPort::create([
            'splitter_id' => $splitter->id,
            'port_no' => 1,
            'status' => 'free',
        ]);
        $outputTwo = SplitterPort::create([
            'splitter_id' => $splitter->id,
            'port_no' => 2,
            'status' => 'free',
        ]);

        $provisioner = app(CableProvisioner::class);
        $cable = $provisioner->createCable(
            [
                'name' => 'CBL-STRENGTH',
                'fiber_count' => 1,
                'tube_count' => 1,
                'a' => ['type' => 'SITE', 'id' => $site->id],
                'b' => ['type' => 'MANHOLE', 'id' => $manhole->id],
            ],
            [[35.0, 34.0], [35.01, 34.01]],
        );
        $fiber = $cable->fibers()->firstOrFail();
        DB::table('closure_fibers')->insert([
            'closure_id' => $closure->id,
            'fiber_id' => $fiber->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/connections', [
            'a' => ['type' => 'FIBER', 'id' => $fiber->id],
            'b' => ['type' => 'SPLITTER_PORT', 'id' => $input->id],
            'color' => '#22c55e',
            'splitter_output_strengths' => [
                (string) $outputOne->id => 70,
                (string) $outputTwo->id => 30,
            ],
        ])->assertCreated();

        $this->assertDatabaseHas('splitter_mappings', [
            'splitter_id' => $splitter->id,
            'input_port_id' => $input->id,
            'output_port_id' => $outputOne->id,
            'notes' => 'Power: 70%',
        ]);
        $this->assertDatabaseHas('splitter_mappings', [
            'splitter_id' => $splitter->id,
            'input_port_id' => $input->id,
            'output_port_id' => $outputTwo->id,
            'notes' => 'Power: 30%',
        ]);

        $response = $this->getJson('/api/manholes/' . $manhole->id);
        $response->assertOk();

        $splitterPorts = collect($response->json('splitter_ports'))->keyBy('id');
        $this->assertSame(70.0, (float) ($splitterPorts[$outputOne->id]['strength_percent'] ?? 0));
        $this->assertSame(30.0, (float) ($splitterPorts[$outputTwo->id]['strength_percent'] ?? 0));
    }
}
