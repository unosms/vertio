<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('nodes', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // TOWER|MANHOLE|BUILDING
            $table->string('name', 255);
            $table->string('legacy_type', 30); // TOWER|MANHOLE|BUILDING
            $table->unsignedBigInteger('legacy_id');
            $table->json('geometry')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['legacy_type', 'legacy_id'], 'nodes_legacy_unique');
            $table->index(['type', 'name'], 'nodes_type_name_idx');
        });

        Schema::create('boxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained('nodes')->cascadeOnDelete();
            $table->string('type', 30)->default('CLOSURE'); // CLOSURE|ODF|CABINET|SPLICE_BOX
            $table->string('name', 255);
            $table->unsignedBigInteger('legacy_closure_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique('legacy_closure_id', 'boxes_legacy_closure_unique');
            $table->index(['node_id', 'type'], 'boxes_node_type_idx');
        });

        Schema::create('ports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('box_id')->constrained('boxes')->cascadeOnDelete();
            $table->string('device_type', 40); // SPLICE_TRAY|PATCH_PANEL|SPLITTER|...
            $table->string('role', 10)->default('BIDIR'); // IN|OUT|BIDIR
            $table->unsignedInteger('port_index')->default(0);
            $table->string('legacy_type', 40)->nullable(); // SPLITTER_PORT|BOX_PORT|...
            $table->unsignedBigInteger('legacy_id')->nullable();
            $table->string('status', 40)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['legacy_type', 'legacy_id'], 'ports_legacy_unique');
            $table->index(['box_id', 'device_type'], 'ports_box_device_idx');
        });

        Schema::create('connectivity_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('box_id')->nullable()->constrained('boxes')->nullOnDelete();
            $table->string('from_endpoint_type', 10); // FIBER|PORT
            $table->unsignedBigInteger('from_endpoint_id');
            $table->string('from_endpoint_ref_type', 40)->nullable(); // SPLITTER_PORT|BOX_PORT|PORT
            $table->string('to_endpoint_type', 10); // FIBER|PORT
            $table->unsignedBigInteger('to_endpoint_id');
            $table->string('to_endpoint_ref_type', 40)->nullable(); // SPLITTER_PORT|BOX_PORT|PORT
            $table->string('connection_type', 20); // SPLICE|PATCH|SPLIT
            $table->boolean('is_directional')->default(false);
            $table->boolean('needs_review')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['box_id', 'connection_type'], 'conn_box_type_idx');
            $table->index(['from_endpoint_type', 'from_endpoint_id'], 'conn_from_idx');
            $table->index(['to_endpoint_type', 'to_endpoint_id'], 'conn_to_idx');
        });

        Schema::create('legacy_connection_maps', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 40); // CONNECTION|SPLICE_EVENT|SPLITTER_MAPPING
            $table->unsignedBigInteger('source_id');
            $table->foreignId('connectivity_connection_id')
                ->constrained('connectivity_connections')
                ->cascadeOnDelete();
            $table->boolean('needs_review')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['source_type', 'source_id'], 'legacy_conn_source_unique');
            $table->index('connectivity_connection_id', 'legacy_conn_idx');
        });

        $this->backfillConnectivityDomain();
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_connection_maps');
        Schema::dropIfExists('connectivity_connections');
        Schema::dropIfExists('ports');
        Schema::dropIfExists('boxes');
        Schema::dropIfExists('nodes');
    }

    private function backfillConnectivityDomain(): void
    {
        $this->backfillNodes();
        $this->backfillBoxes();
        $this->backfillPorts();
        $this->backfillConnections();
    }

    private function backfillNodes(): void
    {
        $this->backfillLegacyNodesFromTable('towers', 'TOWER');
        $this->backfillLegacyNodesFromTable('manholes', 'MANHOLE');
        $this->backfillLegacyNodesFromTable('buildings', 'BUILDING');
    }

    private function backfillLegacyNodesFromTable(string $table, string $legacyType): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }

        $hasLng = Schema::hasColumn($table, 'lng');
        $hasLat = Schema::hasColumn($table, 'lat');
        $columns = ['id', 'name'];
        if ($hasLng) {
            $columns[] = 'lng';
        }
        if ($hasLat) {
            $columns[] = 'lat';
        }
        if (Schema::hasColumn($table, 'description')) {
            $columns[] = 'description';
        }

        $rows = DB::table($table)->get($columns);
        foreach ($rows as $row) {
            $nodeId = (int) ($row->id ?? 0);
            if ($nodeId <= 0) {
                continue;
            }
            $name = trim((string) ($row->name ?? ''));
            if ($name === '') {
                $name = $legacyType . '-' . $nodeId;
            }

            $lng = $hasLng ? (float) ($row->lng ?? 0) : null;
            $lat = $hasLat ? (float) ($row->lat ?? 0) : null;
            $geometry = null;
            if ($hasLng && $hasLat && $lng !== 0.0 && $lat !== 0.0) {
                $geometry = json_encode([
                    'type' => 'Point',
                    'coordinates' => [$lng, $lat],
                ]);
            }

            $metadata = [];
            if (property_exists($row, 'description') && $row->description) {
                $metadata['description'] = (string) $row->description;
            }

            DB::table('nodes')->updateOrInsert(
                [
                    'legacy_type' => $legacyType,
                    'legacy_id' => $nodeId,
                ],
                [
                    'type' => $legacyType,
                    'name' => $name,
                    'geometry' => $geometry,
                    'metadata' => $metadata ? json_encode($metadata) : null,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    private function backfillBoxes(): void
    {
        if (!Schema::hasTable('closures')) {
            return;
        }

        $closures = DB::table('closures')
            ->get([
                'id',
                'name',
                'type',
                'tower_id',
                'manhole_id',
                'building_id',
            ]);

        foreach ($closures as $closure) {
            $legacyClosureId = (int) ($closure->id ?? 0);
            if ($legacyClosureId <= 0) {
                continue;
            }

            [$legacyNodeType, $legacyNodeId] = $this->closureLegacyNodeRef($closure);
            if (!$legacyNodeType || $legacyNodeId <= 0) {
                continue;
            }

            $nodeId = (int) DB::table('nodes')
                ->where('legacy_type', $legacyNodeType)
                ->where('legacy_id', $legacyNodeId)
                ->value('id');
            if ($nodeId <= 0) {
                continue;
            }

            $boxType = $this->mapClosureTypeToBoxType((string) ($closure->type ?? ''));
            $name = trim((string) ($closure->name ?? ''));
            if ($name === '') {
                $name = 'BOX-' . $legacyClosureId;
            }

            DB::table('boxes')->updateOrInsert(
                ['legacy_closure_id' => $legacyClosureId],
                [
                    'node_id' => $nodeId,
                    'type' => $boxType,
                    'name' => $name,
                    'metadata' => json_encode([
                        'legacy_closure_type' => strtoupper((string) ($closure->type ?? '')),
                    ]),
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    private function backfillPorts(): void
    {
        $boxByClosure = DB::table('boxes')
            ->whereNotNull('legacy_closure_id')
            ->pluck('id', 'legacy_closure_id')
            ->all();

        if (Schema::hasTable('splitter_ports') && Schema::hasTable('splitters')) {
            $splitterPorts = DB::table('splitter_ports')
                ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
                ->get([
                    'splitter_ports.id',
                    'splitter_ports.splitter_id',
                    'splitter_ports.port_no',
                    'splitter_ports.status',
                    'splitters.closure_id',
                ]);

            foreach ($splitterPorts as $port) {
                $legacyPortId = (int) ($port->id ?? 0);
                $closureId = (int) ($port->closure_id ?? 0);
                $boxId = (int) ($boxByClosure[$closureId] ?? 0);
                if ($legacyPortId <= 0 || $boxId <= 0) {
                    continue;
                }

                DB::table('ports')->updateOrInsert(
                    [
                        'legacy_type' => 'SPLITTER_PORT',
                        'legacy_id' => $legacyPortId,
                    ],
                    [
                        'box_id' => $boxId,
                        'device_type' => 'SPLITTER',
                        'role' => ((int) ($port->port_no ?? 0) === 0) ? 'IN' : 'OUT',
                        'port_index' => (int) ($port->port_no ?? 0),
                        'status' => (string) ($port->status ?? ''),
                        'metadata' => json_encode([
                            'legacy_splitter_id' => (int) ($port->splitter_id ?? 0),
                        ]),
                        'updated_at' => now(),
                        'created_at' => now(),
                    ],
                );
            }
        }

        if (Schema::hasTable('box_ports')) {
            $boxPorts = DB::table('box_ports')
                ->get(['id', 'closure_id', 'port_no', 'status', 'label']);
            foreach ($boxPorts as $port) {
                $legacyPortId = (int) ($port->id ?? 0);
                $closureId = (int) ($port->closure_id ?? 0);
                $boxId = (int) ($boxByClosure[$closureId] ?? 0);
                if ($legacyPortId <= 0 || $boxId <= 0) {
                    continue;
                }

                DB::table('ports')->updateOrInsert(
                    [
                        'legacy_type' => 'BOX_PORT',
                        'legacy_id' => $legacyPortId,
                    ],
                    [
                        'box_id' => $boxId,
                        'device_type' => 'PATCH_PANEL',
                        'role' => 'BIDIR',
                        'port_index' => (int) ($port->port_no ?? 0),
                        'status' => (string) ($port->status ?? ''),
                        'metadata' => json_encode([
                            'label' => (string) ($port->label ?? ''),
                        ]),
                        'updated_at' => now(),
                        'created_at' => now(),
                    ],
                );
            }
        }
    }

    private function backfillConnections(): void
    {
        $portByLegacy = DB::table('ports')
            ->whereNotNull('legacy_type')
            ->whereNotNull('legacy_id')
            ->get(['id', 'legacy_type', 'legacy_id', 'box_id']);
        $portLookup = [];
        foreach ($portByLegacy as $port) {
            $key = strtoupper((string) $port->legacy_type) . ':' . (int) $port->legacy_id;
            $portLookup[$key] = [
                'id' => (int) $port->id,
                'box_id' => (int) $port->box_id,
            ];
        }

        $fiberClosureIds = [];
        if (Schema::hasTable('closure_fibers')) {
            $rows = DB::table('closure_fibers')->get(['fiber_id', 'closure_id']);
            foreach ($rows as $row) {
                $fiberId = (int) ($row->fiber_id ?? 0);
                $closureId = (int) ($row->closure_id ?? 0);
                if ($fiberId <= 0 || $closureId <= 0) {
                    continue;
                }
                if (!isset($fiberClosureIds[$fiberId])) {
                    $fiberClosureIds[$fiberId] = [];
                }
                if (!in_array($closureId, $fiberClosureIds[$fiberId], true)) {
                    $fiberClosureIds[$fiberId][] = $closureId;
                }
            }
        }

        $boxByClosure = DB::table('boxes')
            ->whereNotNull('legacy_closure_id')
            ->pluck('id', 'legacy_closure_id')
            ->all();

        if (Schema::hasTable('connections')) {
            $rows = DB::table('connections')->get([
                'id',
                'a_type',
                'a_id',
                'b_type',
                'b_id',
                'note',
                'created_at',
                'updated_at',
            ]);
            foreach ($rows as $row) {
                $legacyId = (int) ($row->id ?? 0);
                if ($legacyId <= 0) {
                    continue;
                }
                $payload = $this->buildConnectivityPayloadFromLegacyPair(
                    strtoupper((string) ($row->a_type ?? '')),
                    (int) ($row->a_id ?? 0),
                    strtoupper((string) ($row->b_type ?? '')),
                    (int) ($row->b_id ?? 0),
                    (string) ($row->note ?? ''),
                    $fiberClosureIds,
                    $boxByClosure,
                    $portLookup,
                    false,
                );
                $createdId = $this->insertConnectivityFromLegacy(
                    'CONNECTION',
                    $legacyId,
                    $payload,
                    $row->created_at,
                    $row->updated_at,
                );
                if ($createdId <= 0) {
                    continue;
                }
            }
        }

        if (Schema::hasTable('splice_events')) {
            $rows = DB::table('splice_events')->get([
                'id',
                'closure_id',
                'fiber_a_id',
                'fiber_b_id',
                'notes',
                'created_at',
                'updated_at',
            ]);
            foreach ($rows as $row) {
                $legacyId = (int) ($row->id ?? 0);
                if ($legacyId <= 0) {
                    continue;
                }
                $closureId = (int) ($row->closure_id ?? 0);
                $boxId = (int) ($boxByClosure[$closureId] ?? 0);
                $payload = [
                    'box_id' => $boxId > 0 ? $boxId : null,
                    'from_endpoint_type' => 'FIBER',
                    'from_endpoint_id' => (int) ($row->fiber_a_id ?? 0),
                    'from_endpoint_ref_type' => null,
                    'to_endpoint_type' => 'FIBER',
                    'to_endpoint_id' => (int) ($row->fiber_b_id ?? 0),
                    'to_endpoint_ref_type' => null,
                    'connection_type' => 'SPLICE',
                    'is_directional' => false,
                    'needs_review' => $boxId <= 0,
                    'notes' => (string) ($row->notes ?? ''),
                ];
                $this->insertConnectivityFromLegacy(
                    'SPLICE_EVENT',
                    $legacyId,
                    $payload,
                    $row->created_at,
                    $row->updated_at,
                );
            }
        }

        if (Schema::hasTable('splitter_mappings')) {
            $rows = DB::table('splitter_mappings')
                ->join('splitters', 'splitters.id', '=', 'splitter_mappings.splitter_id')
                ->get([
                    'splitter_mappings.id',
                    'splitter_mappings.input_fiber_id',
                    'splitter_mappings.output_fiber_id',
                    'splitter_mappings.notes',
                    'splitter_mappings.created_at',
                    'splitter_mappings.updated_at',
                    'splitters.closure_id',
                ]);
            foreach ($rows as $row) {
                $legacyId = (int) ($row->id ?? 0);
                $fromFiber = (int) ($row->input_fiber_id ?? 0);
                $toFiber = (int) ($row->output_fiber_id ?? 0);
                if ($legacyId <= 0 || $fromFiber <= 0 || $toFiber <= 0) {
                    continue;
                }
                $closureId = (int) ($row->closure_id ?? 0);
                $boxId = (int) ($boxByClosure[$closureId] ?? 0);
                $payload = [
                    'box_id' => $boxId > 0 ? $boxId : null,
                    'from_endpoint_type' => 'FIBER',
                    'from_endpoint_id' => $fromFiber,
                    'from_endpoint_ref_type' => null,
                    'to_endpoint_type' => 'FIBER',
                    'to_endpoint_id' => $toFiber,
                    'to_endpoint_ref_type' => null,
                    'connection_type' => 'SPLIT',
                    'is_directional' => true,
                    'needs_review' => $boxId <= 0,
                    'notes' => (string) ($row->notes ?? ''),
                ];
                $this->insertConnectivityFromLegacy(
                    'SPLITTER_MAPPING',
                    $legacyId,
                    $payload,
                    $row->created_at,
                    $row->updated_at,
                );
            }
        }
    }

    private function buildConnectivityPayloadFromLegacyPair(
        string $legacyAType,
        int $legacyAId,
        string $legacyBType,
        int $legacyBId,
        string $note,
        array $fiberClosureIds,
        array $boxByClosure,
        array $portLookup,
        bool $directional,
    ): array {
        $from = $this->legacyEndpointToConnectivity(
            $legacyAType,
            $legacyAId,
            $portLookup,
        );
        $to = $this->legacyEndpointToConnectivity(
            $legacyBType,
            $legacyBId,
            $portLookup,
        );

        $boxId = $this->inferBoxIdForLegacyPair(
            $legacyAType,
            $legacyAId,
            $legacyBType,
            $legacyBId,
            $fiberClosureIds,
            $boxByClosure,
            $portLookup,
        );
        $connectionType = $this->inferConnectionType($legacyAType, $legacyBType);
        $needsReview = ($boxId <= 0) || !($from['resolved'] ?? false) || !($to['resolved'] ?? false);

        return [
            'box_id' => $boxId > 0 ? $boxId : null,
            'from_endpoint_type' => $from['endpoint_type'],
            'from_endpoint_id' => $from['endpoint_id'],
            'from_endpoint_ref_type' => $from['endpoint_ref_type'],
            'to_endpoint_type' => $to['endpoint_type'],
            'to_endpoint_id' => $to['endpoint_id'],
            'to_endpoint_ref_type' => $to['endpoint_ref_type'],
            'connection_type' => $connectionType,
            'is_directional' => $directional || $connectionType === 'SPLIT',
            'needs_review' => $needsReview,
            'notes' => $note,
        ];
    }

    private function insertConnectivityFromLegacy(
        string $sourceType,
        int $sourceId,
        array $payload,
        $createdAt,
        $updatedAt,
    ): int {
        $existingMapId = (int) DB::table('legacy_connection_maps')
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->value('connectivity_connection_id');
        if ($existingMapId > 0) {
            return $existingMapId;
        }

        if (
            !in_array($payload['from_endpoint_type'] ?? null, ['FIBER', 'PORT'], true) ||
            !in_array($payload['to_endpoint_type'] ?? null, ['FIBER', 'PORT'], true)
        ) {
            return 0;
        }
        $fromEndpointId = (int) ($payload['from_endpoint_id'] ?? 0);
        $toEndpointId = (int) ($payload['to_endpoint_id'] ?? 0);
        if ($fromEndpointId <= 0 || $toEndpointId <= 0) {
            return 0;
        }

        $now = now();
        $connId = DB::table('connectivity_connections')->insertGetId([
            'box_id' => $payload['box_id'] ?? null,
            'from_endpoint_type' => $payload['from_endpoint_type'],
            'from_endpoint_id' => $fromEndpointId,
            'from_endpoint_ref_type' => $payload['from_endpoint_ref_type'] ?? null,
            'to_endpoint_type' => $payload['to_endpoint_type'],
            'to_endpoint_id' => $toEndpointId,
            'to_endpoint_ref_type' => $payload['to_endpoint_ref_type'] ?? null,
            'connection_type' => $payload['connection_type'] ?? 'PATCH',
            'is_directional' => !empty($payload['is_directional']),
            'needs_review' => !empty($payload['needs_review']),
            'notes' => $payload['notes'] ?? null,
            'created_at' => $createdAt ?? $now,
            'updated_at' => $updatedAt ?? $now,
        ]);

        DB::table('legacy_connection_maps')->insert([
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'connectivity_connection_id' => $connId,
            'needs_review' => !empty($payload['needs_review']),
            'notes' => $payload['notes'] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $connId;
    }

    private function legacyEndpointToConnectivity(
        string $legacyType,
        int $legacyId,
        array $portLookup,
    ): array {
        if ($legacyType === 'FIBER') {
            return [
                'endpoint_type' => 'FIBER',
                'endpoint_id' => $legacyId,
                'endpoint_ref_type' => null,
                'resolved' => true,
            ];
        }

        $key = $legacyType . ':' . $legacyId;
        if (isset($portLookup[$key]['id'])) {
            return [
                'endpoint_type' => 'PORT',
                'endpoint_id' => (int) $portLookup[$key]['id'],
                'endpoint_ref_type' => 'PORT',
                'resolved' => true,
            ];
        }

        return [
            'endpoint_type' => 'PORT',
            'endpoint_id' => $legacyId,
            'endpoint_ref_type' => $legacyType,
            'resolved' => false,
        ];
    }

    private function inferBoxIdForLegacyPair(
        string $legacyAType,
        int $legacyAId,
        string $legacyBType,
        int $legacyBId,
        array $fiberClosureIds,
        array $boxByClosure,
        array $portLookup,
    ): int {
        $aClosureIds = $this->endpointClosureIds(
            $legacyAType,
            $legacyAId,
            $fiberClosureIds,
            $portLookup,
        );
        $bClosureIds = $this->endpointClosureIds(
            $legacyBType,
            $legacyBId,
            $fiberClosureIds,
            $portLookup,
        );

        $intersection = array_values(array_intersect($aClosureIds, $bClosureIds));
        if ($intersection) {
            $closureId = (int) $intersection[0];
            return (int) ($boxByClosure[$closureId] ?? 0);
        }

        $candidate = $aClosureIds ?: $bClosureIds;
        if ($candidate) {
            $closureId = (int) $candidate[0];
            return (int) ($boxByClosure[$closureId] ?? 0);
        }

        return 0;
    }

    private function endpointClosureIds(
        string $legacyType,
        int $legacyId,
        array $fiberClosureIds,
        array $portLookup,
    ): array {
        if ($legacyType === 'FIBER') {
            return $fiberClosureIds[$legacyId] ?? [];
        }

        $lookupKey = $legacyType . ':' . $legacyId;
        if (!isset($portLookup[$lookupKey]['box_id'])) {
            return [];
        }
        $boxId = (int) $portLookup[$lookupKey]['box_id'];
        if ($boxId <= 0) {
            return [];
        }
        $closureId = (int) DB::table('boxes')
            ->where('id', $boxId)
            ->value('legacy_closure_id');
        return $closureId > 0 ? [$closureId] : [];
    }

    private function inferConnectionType(string $legacyAType, string $legacyBType): string
    {
        if ($legacyAType === 'FIBER' && $legacyBType === 'FIBER') {
            return 'SPLICE';
        }
        if ($legacyAType === 'SPLITTER_PORT' || $legacyBType === 'SPLITTER_PORT') {
            return 'SPLIT';
        }
        return 'PATCH';
    }

    private function closureLegacyNodeRef(object $closure): array
    {
        if ((int) ($closure->tower_id ?? 0) > 0) {
            return ['TOWER', (int) $closure->tower_id];
        }
        if ((int) ($closure->manhole_id ?? 0) > 0) {
            return ['MANHOLE', (int) $closure->manhole_id];
        }
        if ((int) ($closure->building_id ?? 0) > 0) {
            return ['BUILDING', (int) $closure->building_id];
        }
        return [null, 0];
    }

    private function mapClosureTypeToBoxType(string $closureType): string
    {
        $normalized = strtoupper(trim($closureType));
        if ($normalized === 'ODF') {
            return 'ODF';
        }
        if (in_array($normalized, ['CABINET', 'MDF', 'IDF'], true)) {
            return 'CABINET';
        }
        if (in_array($normalized, ['FSB', 'FCSB', 'FSSB', 'FCB', 'FAT'], true)) {
            return 'SPLICE_BOX';
        }
        return 'CLOSURE';
    }
};
