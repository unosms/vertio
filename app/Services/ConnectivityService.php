<?php

namespace App\Services;

use App\Models\Box;
use App\Models\Cable;
use App\Models\Connection;
use App\Models\ConnectivityConnection;
use App\Models\Fiber;
use App\Models\ManholeClosure;
use App\Models\Node;
use App\Models\Port;
use App\Models\Splitter;
use App\Models\SplitterPort;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ConnectivityService
{
    public function lookupLegacyNode(string $legacyType, int $legacyId): ?Node
    {
        $type = strtoupper(trim($legacyType));
        if ($type === '' || $legacyId <= 0) {
            return null;
        }

        $existing = Node::findByLegacy($type, $legacyId);
        if ($existing) {
            return $existing;
        }

        $table = $type === 'TOWER'
            ? 'towers'
            : ($type === 'MANHOLE'
                ? 'manholes'
                : ($type === 'BUILDING' ? 'buildings' : null));
        if (!$table || !Schema::hasTable($table)) {
            return null;
        }

        $row = DB::table($table)->where('id', $legacyId)->first();
        if (!$row) {
            return null;
        }

        $name = trim((string) ($row->name ?? ''));
        $geometry = null;
        if (isset($row->lng, $row->lat) && is_numeric($row->lng) && is_numeric($row->lat)) {
            $geometry = [
                'type' => 'Point',
                'coordinates' => [(float) $row->lng, (float) $row->lat],
            ];
        }

        return Node::upsertLegacy(
            $type,
            $legacyId,
            $name !== '' ? $name : ($type . '-' . $legacyId),
            $geometry,
            null,
        );
    }

    public function nodeFibers(Node $node): array
    {
        $boxes = $this->syncBoxesAndPortsForNode($node);
        $cableIds = $this->cableIdsForNode($node);
        if (!$cableIds) {
            return [
                'node' => $this->serializeNode($node),
                'fibers' => [],
                'grouped' => [],
            ];
        }

        $cables = Cable::query()
            ->whereIn('id', $cableIds)
            ->with([
                'fibers' => fn($q) => $q->orderBy('fiber_no')->with('tube'),
                'tubes' => fn($q) => $q->orderBy('tube_no'),
            ])
            ->orderBy('id')
            ->get();

        $allFiberIds = $cables
            ->flatMap(fn($cable) => $cable->fibers->pluck('id'))
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->values()
            ->all();

        $connectedFiberIds = ConnectivityConnection::query()
            ->where(function ($query) use ($allFiberIds) {
                $query->where(function ($q) use ($allFiberIds) {
                    $q->where('from_endpoint_type', 'FIBER')
                        ->whereIn('from_endpoint_id', $allFiberIds);
                })->orWhere(function ($q) use ($allFiberIds) {
                    $q->where('to_endpoint_type', 'FIBER')
                        ->whereIn('to_endpoint_id', $allFiberIds);
                });
            })
            ->get(['from_endpoint_type', 'from_endpoint_id', 'to_endpoint_type', 'to_endpoint_id'])
            ->flatMap(function ($row) {
                $ids = [];
                if (strtoupper((string) $row->from_endpoint_type) === 'FIBER') {
                    $ids[] = (int) $row->from_endpoint_id;
                }
                if (strtoupper((string) $row->to_endpoint_type) === 'FIBER') {
                    $ids[] = (int) $row->to_endpoint_id;
                }
                return $ids;
            })
            ->unique()
            ->values()
            ->all();
        $connectedSet = array_flip($connectedFiberIds);

        $localClosureIds = $boxes
            ->pluck('legacy_closure_id')
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->values()
            ->all();
        $localClosureSet = array_flip($localClosureIds);

        $closureRows = $allFiberIds
            ? DB::table('closure_fibers')
                ->whereIn('fiber_id', $allFiberIds)
                ->get(['fiber_id', 'closure_id'])
            : collect();
        $closureIdsByFiber = [];
        foreach ($closureRows as $row) {
            $fiberId = (int) ($row->fiber_id ?? 0);
            $closureId = (int) ($row->closure_id ?? 0);
            if ($fiberId <= 0 || $closureId <= 0) {
                continue;
            }
            if (!isset($closureIdsByFiber[$fiberId])) {
                $closureIdsByFiber[$fiberId] = [];
            }
            if (!in_array($closureId, $closureIdsByFiber[$fiberId], true)) {
                $closureIdsByFiber[$fiberId][] = $closureId;
            }
        }

        $flat = [];
        $grouped = [];
        foreach ($cables as $cable) {
            $fibersByTube = [];
            foreach ($cable->fibers as $fiber) {
                $tubeNo = (int) ($fiber->tube?->tube_no ?? 1);
                if ($tubeNo <= 0) {
                    $tubeNo = 1;
                }
                if (!isset($fibersByTube[$tubeNo])) {
                    $fibersByTube[$tubeNo] = [];
                }
                $fibersByTube[$tubeNo][] = $fiber;
            }
            ksort($fibersByTube);

            $tubeRows = [];
            foreach ($fibersByTube as $tubeNo => $tubeFibers) {
                usort($tubeFibers, fn($a, $b) => (int) ($a->fiber_no ?? 0) <=> (int) ($b->fiber_no ?? 0));
                $rows = [];
                foreach (array_values($tubeFibers) as $index => $fiber) {
                    $fiberId = (int) ($fiber->id ?? 0);
                    $hasLocalClosure = false;
                    foreach (($closureIdsByFiber[$fiberId] ?? []) as $closureId) {
                        if (isset($localClosureSet[(int) $closureId])) {
                            $hasLocalClosure = true;
                            break;
                        }
                    }
                    $status = isset($connectedSet[$fiberId])
                        ? 'CONNECTED'
                        : ($hasLocalClosure ? 'AT_BOX' : 'AVAILABLE');

                    $row = [
                        'fiber_id' => $fiberId,
                        'cable_id' => (int) $cable->id,
                        'cable_name' => (string) ($cable->name ?? ('CBL-' . $cable->id)),
                        'tube_index' => (int) $tubeNo,
                        'core_index' => $index + 1,
                        'fiber_no' => (int) ($fiber->fiber_no ?? 0),
                        'color_code' => (string) ($fiber->color ?? ''),
                        'status' => $status,
                    ];
                    $rows[] = $row;
                    $flat[] = $row;
                }

                $tubeRows[] = [
                    'tube_index' => (int) $tubeNo,
                    'fibers' => $rows,
                ];
            }

            $grouped[] = [
                'cable_id' => (int) $cable->id,
                'cable_name' => (string) ($cable->name ?? ('CBL-' . $cable->id)),
                'tubes' => $tubeRows,
            ];
        }

        return [
            'node' => $this->serializeNode($node),
            'fibers' => $flat,
            'grouped' => $grouped,
        ];
    }

    public function nodeBoxes(Node $node): array
    {
        $boxes = $this->syncBoxesAndPortsForNode($node)->load('ports');
        $payload = $boxes->map(function (Box $box) {
            $splitters = [];
            $closureId = (int) ($box->legacy_closure_id ?? 0);
            if ($closureId > 0) {
                $splitters = Splitter::query()
                    ->where('closure_id', $closureId)
                    ->with(['ports' => fn($q) => $q->orderBy('port_no')])
                    ->orderBy('id')
                    ->get()
                    ->map(fn(Splitter $splitter) => [
                        'id' => (int) $splitter->id,
                        'ratio' => (string) $splitter->ratio,
                        'in_port_label' => (string) $splitter->in_port_label,
                        'ports' => $splitter->ports->map(fn(SplitterPort $port) => [
                            'id' => (int) $port->id,
                            'port_no' => (int) $port->port_no,
                            'status' => (string) ($port->status ?? ''),
                        ])->values()->all(),
                    ])
                    ->values()
                    ->all();
            }

            return [
                'id' => (int) $box->id,
                'node_id' => (int) $box->node_id,
                'type' => (string) $box->type,
                'name' => (string) $box->name,
                'legacy_closure_id' => $closureId > 0 ? $closureId : null,
                'ports' => $box->ports->map(fn(Port $port) => [
                    'id' => (int) $port->id,
                    'device_type' => (string) $port->device_type,
                    'role' => (string) $port->role,
                    'index' => (int) $port->port_index,
                    'legacy_type' => $port->legacy_type ? (string) $port->legacy_type : null,
                    'legacy_id' => $port->legacy_id ? (int) $port->legacy_id : null,
                    'status' => $port->status ? (string) $port->status : null,
                ])->values()->all(),
                'splitters' => $splitters,
            ];
        })->values()->all();

        return [
            'node' => $this->serializeNode($node),
            'boxes' => $payload,
        ];
    }

    public function nodeConnectivity(Node $node): array
    {
        $boxes = $this->syncBoxesAndPortsForNode($node);
        $boxIds = $boxes->pluck('id')->map(fn($id) => (int) $id)->values()->all();

        $connections = $boxIds
            ? ConnectivityConnection::query()
                ->whereIn('box_id', $boxIds)
                ->orderByDesc('id')
                ->get()
            : collect();

        return [
            'node' => $this->serializeNode($node),
            'connections' => $connections->map(function (ConnectivityConnection $connection) {
                $from = $this->canonicalizeStoredEndpoint(
                    (string) $connection->from_endpoint_type,
                    (int) $connection->from_endpoint_id,
                    $connection->from_endpoint_ref_type ? (string) $connection->from_endpoint_ref_type : null,
                );
                $to = $this->canonicalizeStoredEndpoint(
                    (string) $connection->to_endpoint_type,
                    (int) $connection->to_endpoint_id,
                    $connection->to_endpoint_ref_type ? (string) $connection->to_endpoint_ref_type : null,
                );

                return [
                    'id' => (int) $connection->id,
                    'box_id' => $connection->box_id ? (int) $connection->box_id : null,
                    'from_endpoint_type' => (string) $from['type'],
                    'from_endpoint_id' => (int) $from['id'],
                    'from_endpoint_ref_type' => !empty($from['ref_type'])
                        ? (string) $from['ref_type']
                        : null,
                    'to_endpoint_type' => (string) $to['type'],
                    'to_endpoint_id' => (int) $to['id'],
                    'to_endpoint_ref_type' => !empty($to['ref_type'])
                        ? (string) $to['ref_type']
                        : null,
                    'connection_type' => (string) $connection->connection_type,
                    'is_directional' => (bool) $connection->is_directional,
                    'needs_review' => (bool) $connection->needs_review,
                    'notes' => $connection->notes,
                ];
            })->values()->all(),
        ];
    }

    public function connect(array $data, ?int $userId = null): ConnectivityConnection
    {
        $box = Box::query()->findOrFail((int) ($data['box_id'] ?? 0));
        $from = $this->normalizeEndpoint($data, 'from');
        $to = $this->normalizeEndpoint($data, 'to');
        $connectionType = strtoupper(trim((string) ($data['connection_type'] ?? 'SPLICE')));
        $notes = trim((string) ($data['notes'] ?? ''));
        $multicast = !empty($data['multicast']);

        if (!in_array($connectionType, ['SPLICE', 'PATCH', 'SPLIT'], true)) {
            throw ValidationException::withMessages([
                'connection_type' => 'connection_type must be SPLICE, PATCH, or SPLIT.',
            ]);
        }
        if ($this->endpointKey($from) === $this->endpointKey($to)) {
            throw ValidationException::withMessages([
                'from_endpoint_id' => 'Endpoints must be different.',
            ]);
        }

        $this->assertEndpointBelongsToBox($box, $from);
        $this->assertEndpointBelongsToBox($box, $to);

        if (!$multicast) {
            $this->assertEndpointFree($from);
            $this->assertEndpointFree($to);
        }

        $isDirectional = $connectionType === 'SPLIT';
        if ($isDirectional) {
            $ordered = $this->orientSplitEndpoints($from, $to);
            $from = $ordered['from'];
            $to = $ordered['to'];
            $this->assertSplitConnectionDirection($from, $to);
        } else {
            if (strcmp($this->endpointKey($from), $this->endpointKey($to)) > 0) {
                [$from, $to] = [$to, $from];
            }
        }
        $this->assertSplitterPortRules($from, $to);

        $connection = ConnectivityConnection::query()->create([
            'box_id' => (int) $box->id,
            'from_endpoint_type' => $from['type'],
            'from_endpoint_id' => $from['id'],
            'from_endpoint_ref_type' => $from['ref_type'],
            'to_endpoint_type' => $to['type'],
            'to_endpoint_id' => $to['id'],
            'to_endpoint_ref_type' => $to['ref_type'],
            'connection_type' => $connectionType,
            'is_directional' => $isDirectional,
            'needs_review' => false,
            'created_by' => $userId,
            'notes' => $notes !== '' ? $notes : null,
        ]);

        $legacy = $this->legacyPairFromEndpoints($from, $to);
        if ($legacy) {
            $this->mirrorLegacyConnection(
                $legacy['a_type'],
                $legacy['a_id'],
                $legacy['b_type'],
                $legacy['b_id'],
                $notes !== '' ? $notes : null,
            );
        }

        return $connection;
    }

    public function createSplitter(array $data): array
    {
        $box = Box::query()->findOrFail((int) ($data['box_id'] ?? 0));
        $ratio = trim((string) ($data['ratio'] ?? '1:8'));
        $inputLabel = trim((string) ($data['in_port_label'] ?? 'IN'));
        if (!preg_match('/^1\s*:\s*(\d+)$/', $ratio, $matches)) {
            throw ValidationException::withMessages([
                'ratio' => 'ratio must be in 1:N format.',
            ]);
        }
        $outputs = (int) ($matches[1] ?? 0);
        if ($outputs < 1 || $outputs > 256) {
            throw ValidationException::withMessages([
                'ratio' => 'N in 1:N must be between 1 and 256.',
            ]);
        }

        $closureId = (int) ($box->legacy_closure_id ?? 0);
        if ($closureId <= 0) {
            throw ValidationException::withMessages([
                'box_id' => 'Selected box is not mapped to a legacy closure.',
            ]);
        }

        $splitter = Splitter::query()->create([
            'closure_id' => $closureId,
            'ratio' => $ratio,
            'in_port_label' => $inputLabel !== '' ? $inputLabel : 'IN',
        ]);
        SplitterPort::query()->create([
            'splitter_id' => (int) $splitter->id,
            'port_no' => 0,
            'status' => 'input',
        ]);
        for ($i = 1; $i <= $outputs; $i++) {
            SplitterPort::query()->create([
                'splitter_id' => (int) $splitter->id,
                'port_no' => $i,
                'status' => 'free',
            ]);
        }

        $this->syncPortsForBoxes(collect([$box]));

        $ports = Port::query()
            ->where('box_id', (int) $box->id)
            ->where('legacy_type', 'SPLITTER_PORT')
            ->whereIn('legacy_id', SplitterPort::query()
                ->where('splitter_id', (int) $splitter->id)
                ->pluck('id')
                ->all())
            ->orderBy('port_index')
            ->get();

        return [
            'splitter' => [
                'id' => (int) $splitter->id,
                'ratio' => (string) $splitter->ratio,
                'in_port_label' => (string) $splitter->in_port_label,
            ],
            'ports' => $ports->map(fn(Port $port) => [
                'id' => (int) $port->id,
                'legacy_id' => $port->legacy_id ? (int) $port->legacy_id : null,
                'role' => (string) $port->role,
                'index' => (int) $port->port_index,
            ])->values()->all(),
        ];
    }

    public function trace(array $data): array
    {
        $start = $this->normalizeEndpoint([
            'from_endpoint_type' => $data['endpoint_type'] ?? null,
            'from_endpoint_id' => $data['endpoint_id'] ?? null,
            'from_endpoint_ref_type' => $data['endpoint_ref_type'] ?? null,
        ], 'from');
        $direction = strtoupper(trim((string) ($data['direction'] ?? 'DOWNSTREAM')));
        if (!in_array($direction, ['DOWNSTREAM', 'UPSTREAM', 'BOTH'], true)) {
            $direction = 'DOWNSTREAM';
        }

        $connections = ConnectivityConnection::query()
            ->orderBy('id')
            ->get();

        $visited = [$this->endpointKey($start) => true];
        $queue = [$start];
        $steps = [];
        while ($queue) {
            $current = array_shift($queue);
            foreach ($connections as $connection) {
                $from = $this->canonicalizeStoredEndpoint(
                    (string) $connection->from_endpoint_type,
                    (int) $connection->from_endpoint_id,
                    $connection->from_endpoint_ref_type ? (string) $connection->from_endpoint_ref_type : null,
                );
                $to = $this->canonicalizeStoredEndpoint(
                    (string) $connection->to_endpoint_type,
                    (int) $connection->to_endpoint_id,
                    $connection->to_endpoint_ref_type ? (string) $connection->to_endpoint_ref_type : null,
                );
                foreach ($this->traceEdges($from, $to, (bool) $connection->is_directional, $direction) as $edge) {
                    if ($this->endpointKey($edge['from']) !== $this->endpointKey($current)) {
                        continue;
                    }
                    $key = $this->endpointKey($edge['to']);
                    if (isset($visited[$key])) {
                        continue;
                    }
                    $visited[$key] = true;
                    $queue[] = $edge['to'];
                    $steps[] = [
                        'connection_id' => (int) $connection->id,
                        'connection_type' => (string) $connection->connection_type,
                        'box_id' => $connection->box_id ? (int) $connection->box_id : null,
                        'from' => $edge['from'],
                        'to' => $edge['to'],
                        'notes' => $connection->notes,
                    ];
                }
            }
            $this->appendTraceSplitterEdges($current, $direction, $visited, $queue, $steps);
        }

        return [
            'start' => $start,
            'direction' => strtolower($direction),
            'visited_count' => count($visited),
            'steps' => $steps,
        ];
    }

    private function normalizeEndpoint(array $data, string $prefix): array
    {
        $type = strtoupper(trim((string) ($data[$prefix . '_endpoint_type'] ?? '')));
        $id = (int) ($data[$prefix . '_endpoint_id'] ?? 0);
        $refType = strtoupper(trim((string) ($data[$prefix . '_endpoint_ref_type'] ?? '')));
        if (!in_array($type, ['FIBER', 'PORT'], true) || $id <= 0) {
            throw ValidationException::withMessages([
                $prefix . '_endpoint_id' => 'Endpoint must be FIBER|PORT with positive ID.',
            ]);
        }
        if ($type === 'FIBER') {
            return [
                'type' => 'FIBER',
                'id' => $id,
                'ref_type' => null,
                'legacy_type' => null,
                'legacy_id' => null,
            ];
        }

        return $this->resolvePortEndpoint($id, $refType, $prefix);
    }

    private function endpointKey(array $endpoint): string
    {
        if (($endpoint['type'] ?? '') === 'PORT') {
            return 'PORT:' . (int) ($endpoint['id'] ?? 0);
        }
        return 'FIBER:' . (int) ($endpoint['id'] ?? 0);
    }

    private function assertEndpointBelongsToBox(Box $box, array $endpoint): void
    {
        if (($endpoint['type'] ?? '') === 'FIBER') {
            $fiberId = (int) ($endpoint['id'] ?? 0);
            $closureId = (int) ($box->legacy_closure_id ?? 0);
            if ($closureId <= 0) {
                throw ValidationException::withMessages([
                    'box_id' => 'Fiber endpoints require a box mapped to a closure.',
                ]);
            }
            $exists = DB::table('closure_fibers')
                ->where('closure_id', $closureId)
                ->where('fiber_id', $fiberId)
                ->exists();
            if ($exists) {
                return;
            }

            $fiber = Fiber::query()->find($fiberId);
            if (!$fiber) {
                throw ValidationException::withMessages([
                    'from_endpoint_id' => 'Fiber not found.',
                ]);
            }
            $touchesNode = $this->cableTouchesNode((int) $fiber->cable_id, $box->node);
            if (!$touchesNode) {
                throw ValidationException::withMessages([
                    'from_endpoint_id' => 'Fiber cable is not present at this node.',
                ]);
            }
            DB::table('closure_fibers')->updateOrInsert(
                ['closure_id' => $closureId, 'fiber_id' => $fiberId],
                ['updated_at' => now(), 'created_at' => now()],
            );
            return;
        }

        $id = (int) ($endpoint['id'] ?? 0);
        $exists = Port::query()
            ->where('id', $id)
            ->where('box_id', (int) $box->id)
            ->exists();
        if (!$exists) {
            throw ValidationException::withMessages([
                'from_endpoint_id' => 'Port does not belong to this box.',
            ]);
        }
    }

    private function assertEndpointFree(array $endpoint): void
    {
        $exists = ConnectivityConnection::query()
            ->where(function ($query) use ($endpoint) {
                $this->applyEndpointMatchQuery($query, 'from', $endpoint);
            })
            ->orWhere(function ($query) use ($endpoint) {
                $this->applyEndpointMatchQuery($query, 'to', $endpoint);
            })
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages([
                'from_endpoint_id' => 'Endpoint is already connected.',
            ]);
        }
    }

    private function orientSplitEndpoints(array $a, array $b): array
    {
        $aRole = $this->endpointPortRole($a);
        $bRole = $this->endpointPortRole($b);
        if ($aRole === 'IN' && $bRole === 'OUT') {
            return ['from' => $a, 'to' => $b];
        }
        if ($aRole === 'OUT' && $bRole === 'IN') {
            return ['from' => $b, 'to' => $a];
        }
        if ($aRole === 'IN') {
            return ['from' => $b, 'to' => $a];
        }
        if ($bRole === 'IN') {
            return ['from' => $a, 'to' => $b];
        }
        if ($aRole === 'OUT') {
            return ['from' => $a, 'to' => $b];
        }
        if ($bRole === 'OUT') {
            return ['from' => $b, 'to' => $a];
        }
        return ['from' => $a, 'to' => $b];
    }

    private function endpointPortRole(array $endpoint): ?string
    {
        if (($endpoint['type'] ?? '') !== 'PORT') {
            return null;
        }
        $port = $this->endpointPortModel($endpoint);
        if (!$port) {
            return null;
        }
        $role = strtoupper((string) ($port->role ?? ''));
        if (in_array($role, ['IN', 'OUT', 'BIDIR'], true)) {
            return $role;
        }
        return null;
    }

    private function assertSplitConnectionDirection(array $from, array $to): void
    {
        $fromPort = $this->endpointPortModel($from);
        $toPort = $this->endpointPortModel($to);
        $fromRole = $this->endpointPortRole($from);
        $toRole = $this->endpointPortRole($to);

        $isFromSplitter = $fromPort && strtoupper((string) ($fromPort->device_type ?? '')) === 'SPLITTER';
        $isToSplitter = $toPort && strtoupper((string) ($toPort->device_type ?? '')) === 'SPLITTER';

        if (!$isFromSplitter && !$isToSplitter) {
            throw ValidationException::withMessages([
                'connection_type' => 'SPLIT connections must include a splitter port endpoint.',
            ]);
        }

        if ($isFromSplitter && $isToSplitter) {
            if ($fromRole !== 'IN' || $toRole !== 'OUT') {
                throw ValidationException::withMessages([
                    'connection_type' => 'When splitting between splitter ports, direction must be IN -> OUT.',
                ]);
            }
            return;
        }

        if ($isFromSplitter && $fromRole === 'IN') {
            throw ValidationException::withMessages([
                'connection_type' => 'Splitter input must be the destination endpoint for fiber feed.',
            ]);
        }
        if ($isToSplitter && $toRole === 'OUT') {
            throw ValidationException::withMessages([
                'connection_type' => 'Splitter output must be the source endpoint toward branch fiber.',
            ]);
        }
    }

    private function assertSplitterPortRules(array $from, array $to): void
    {
        foreach ([$from, $to] as $endpoint) {
            $port = $this->endpointPortModel($endpoint);
            if (!$port || strtoupper((string) ($port->device_type ?? '')) !== 'SPLITTER') {
                continue;
            }
            $alreadyUsed = ConnectivityConnection::query()
                ->where(function ($query) use ($endpoint) {
                    $this->applyEndpointMatchQuery($query, 'from', $endpoint);
                })
                ->orWhere(function ($query) use ($endpoint) {
                    $this->applyEndpointMatchQuery($query, 'to', $endpoint);
                })
                ->exists();
            if ($alreadyUsed) {
                $role = strtoupper((string) ($port->role ?? 'BIDIR'));
                if ($role === 'IN') {
                    throw ValidationException::withMessages([
                        'from_endpoint_id' => 'Splitter input can only have one incoming connection.',
                    ]);
                }
                if ($role === 'OUT') {
                    throw ValidationException::withMessages([
                        'from_endpoint_id' => 'Splitter output can only have one outgoing connection.',
                    ]);
                }
                throw ValidationException::withMessages([
                    'from_endpoint_id' => 'Splitter port is already connected.',
                ]);
            }
        }
    }

    private function endpointPortModel(array $endpoint): ?Port
    {
        if (($endpoint['type'] ?? '') !== 'PORT') {
            return null;
        }
        $id = (int) ($endpoint['id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        return Port::query()->find($id);
    }

    private function applyEndpointMatchQuery($query, string $side, array $endpoint): void
    {
        $sidePrefix = strtolower($side) === 'to' ? 'to' : 'from';
        $typeCol = $sidePrefix . '_endpoint_type';
        $idCol = $sidePrefix . '_endpoint_id';
        $refCol = $sidePrefix . '_endpoint_ref_type';
        $endpointType = strtoupper((string) ($endpoint['type'] ?? ''));
        $endpointId = (int) ($endpoint['id'] ?? 0);
        $endpointRef = strtoupper((string) ($endpoint['ref_type'] ?? ''));
        $legacyType = strtoupper((string) ($endpoint['legacy_type'] ?? ''));
        $legacyId = (int) ($endpoint['legacy_id'] ?? 0);

        $query->where($typeCol, $endpointType)
            ->where(function ($matchQuery) use (
                $idCol,
                $refCol,
                $endpointType,
                $endpointId,
                $endpointRef,
                $legacyType,
                $legacyId
            ) {
                $matchQuery->where(function ($exactQuery) use (
                    $idCol,
                    $refCol,
                    $endpointType,
                    $endpointId,
                    $endpointRef
                ) {
                    $exactQuery->where($idCol, $endpointId);
                    if ($endpointType === 'PORT') {
                        $exactQuery->where(function ($refQuery) use ($refCol, $endpointRef) {
                            $refQuery->where($refCol, $endpointRef ?: 'PORT')
                                ->orWhereNull($refCol);
                        });
                    } else {
                        $exactQuery->whereNull($refCol);
                    }
                });

                if ($endpointType === 'PORT' && $legacyType !== '' && $legacyId > 0) {
                    $matchQuery->orWhere(function ($legacyQuery) use (
                        $idCol,
                        $refCol,
                        $legacyType,
                        $legacyId
                    ) {
                        $legacyQuery->where($idCol, $legacyId)
                            ->where($refCol, $legacyType);
                    });
                }
            });
    }

    private function legacyPairFromEndpoints(array $from, array $to): ?array
    {
        $a = $this->toLegacyEndpoint($from);
        $b = $this->toLegacyEndpoint($to);
        if (!$a || !$b) {
            return null;
        }
        return [
            'a_type' => $a['type'],
            'a_id' => $a['id'],
            'b_type' => $b['type'],
            'b_id' => $b['id'],
        ];
    }

    private function toLegacyEndpoint(array $endpoint): ?array
    {
        $type = strtoupper((string) ($endpoint['type'] ?? ''));
        $id = (int) ($endpoint['id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        if ($type === 'FIBER') {
            return ['type' => 'FIBER', 'id' => $id];
        }
        if ($type !== 'PORT') {
            return null;
        }
        $refType = strtoupper((string) ($endpoint['ref_type'] ?? ''));
        if ($refType !== '' && $refType !== 'PORT') {
            return ['type' => $refType, 'id' => $id];
        }
        $port = Port::query()->find($id);
        if (!$port || !$port->legacy_type || !$port->legacy_id) {
            return null;
        }
        return [
            'type' => strtoupper((string) $port->legacy_type),
            'id' => (int) $port->legacy_id,
        ];
    }

    private function mirrorLegacyConnection(string $aType, int $aId, string $bType, int $bId, ?string $note): void
    {
        $aType = strtoupper(trim($aType));
        $bType = strtoupper(trim($bType));
        if ($aType === '' || $bType === '' || $aId <= 0 || $bId <= 0) {
            return;
        }
        $aKey = $aType . ':' . $aId;
        $bKey = $bType . ':' . $bId;
        if (strcmp($aKey, $bKey) > 0) {
            [$aType, $aId, $bType, $bId] = [$bType, $bId, $aType, $aId];
        }
        $exists = Connection::query()
            ->where('a_type', $aType)
            ->where('a_id', $aId)
            ->where('b_type', $bType)
            ->where('b_id', $bId)
            ->exists();
        if ($exists) {
            return;
        }
        Connection::query()->create([
            'a_type' => $aType,
            'a_id' => $aId,
            'b_type' => $bType,
            'b_id' => $bId,
            'note' => $note,
        ]);
    }

    private function traceEdges(array $from, array $to, bool $directional, string $direction): array
    {
        if (!$directional || $direction === 'BOTH') {
            return [
                ['from' => $from, 'to' => $to],
                ['from' => $to, 'to' => $from],
            ];
        }
        if ($direction === 'UPSTREAM') {
            return [['from' => $to, 'to' => $from]];
        }
        return [['from' => $from, 'to' => $to]];
    }

    private function resolvePortEndpoint(int $id, string $refType, string $prefix): array
    {
        $port = null;
        $normalizedRefType = strtoupper(trim($refType));
        if ($normalizedRefType === '' || $normalizedRefType === 'PORT') {
            $port = Port::query()->find($id);
        } else {
            $port = Port::query()
                ->where('legacy_type', $normalizedRefType)
                ->where('legacy_id', $id)
                ->first();
        }

        if (!$port) {
            throw ValidationException::withMessages([
                $prefix . '_endpoint_id' => 'Port endpoint was not found.',
            ]);
        }

        return [
            'type' => 'PORT',
            'id' => (int) $port->id,
            'ref_type' => 'PORT',
            'legacy_type' => $port->legacy_type ? strtoupper((string) $port->legacy_type) : null,
            'legacy_id' => $port->legacy_id ? (int) $port->legacy_id : null,
        ];
    }

    private function canonicalizeStoredEndpoint(string $type, int $id, ?string $refType): array
    {
        $endpointType = strtoupper(trim($type));
        $endpointId = (int) $id;
        $endpointRef = strtoupper(trim((string) $refType));
        if ($endpointType !== 'PORT') {
            return [
                'type' => $endpointType,
                'id' => $endpointId,
                'ref_type' => null,
                'legacy_type' => null,
                'legacy_id' => null,
            ];
        }

        $port = null;
        if ($endpointRef === '' || $endpointRef === 'PORT') {
            $port = Port::query()->find($endpointId);
        } else {
            $port = Port::query()
                ->where('legacy_type', $endpointRef)
                ->where('legacy_id', $endpointId)
                ->first();
        }
        if (!$port) {
            return [
                'type' => 'PORT',
                'id' => $endpointId,
                'ref_type' => $endpointRef !== '' ? $endpointRef : 'PORT',
                'legacy_type' => null,
                'legacy_id' => null,
            ];
        }

        return [
            'type' => 'PORT',
            'id' => (int) $port->id,
            'ref_type' => 'PORT',
            'legacy_type' => $port->legacy_type ? strtoupper((string) $port->legacy_type) : null,
            'legacy_id' => $port->legacy_id ? (int) $port->legacy_id : null,
        ];
    }

    private function appendTraceSplitterEdges(
        array $current,
        string $direction,
        array &$visited,
        array &$queue,
        array &$steps,
    ): void {
        if (($current['type'] ?? '') !== 'PORT') {
            return;
        }
        $port = Port::query()->find((int) ($current['id'] ?? 0));
        if (!$port || strtoupper((string) ($port->device_type ?? '')) !== 'SPLITTER') {
            return;
        }
        $legacyPortId = (int) ($port->legacy_id ?? 0);
        if (strtoupper((string) ($port->legacy_type ?? '')) !== 'SPLITTER_PORT' || $legacyPortId <= 0) {
            return;
        }
        $legacyPort = SplitterPort::query()->find($legacyPortId);
        if (!$legacyPort) {
            return;
        }
        $legacyPorts = SplitterPort::query()
            ->where('splitter_id', (int) $legacyPort->splitter_id)
            ->orderBy('port_no')
            ->get(['id', 'port_no']);
        if ($legacyPorts->isEmpty()) {
            return;
        }
        $appPortByLegacy = Port::query()
            ->where('box_id', (int) $port->box_id)
            ->where('legacy_type', 'SPLITTER_PORT')
            ->whereIn('legacy_id', $legacyPorts->pluck('id')->map(fn($id) => (int) $id)->all())
            ->get()
            ->mapWithKeys(fn(Port $item) => [(int) $item->legacy_id => $item])
            ->all();

        $currentPortNo = (int) $legacyPort->port_no;
        foreach ($legacyPorts as $candidate) {
            $candidateNo = (int) $candidate->port_no;
            if ($candidateNo === $currentPortNo) {
                continue;
            }
            $target = $appPortByLegacy[(int) $candidate->id] ?? null;
            if (!$target) {
                continue;
            }

            $from = null;
            $to = null;
            if ($direction === 'DOWNSTREAM') {
                if ($currentPortNo !== 0 || $candidateNo <= 0) {
                    continue;
                }
                $from = [
                    'type' => 'PORT',
                    'id' => (int) $port->id,
                    'ref_type' => 'PORT',
                    'legacy_type' => 'SPLITTER_PORT',
                    'legacy_id' => $legacyPortId,
                ];
                $to = [
                    'type' => 'PORT',
                    'id' => (int) $target->id,
                    'ref_type' => 'PORT',
                    'legacy_type' => 'SPLITTER_PORT',
                    'legacy_id' => (int) $target->legacy_id,
                ];
            } elseif ($direction === 'UPSTREAM') {
                if ($currentPortNo <= 0 || $candidateNo !== 0) {
                    continue;
                }
                $from = [
                    'type' => 'PORT',
                    'id' => (int) $port->id,
                    'ref_type' => 'PORT',
                    'legacy_type' => 'SPLITTER_PORT',
                    'legacy_id' => $legacyPortId,
                ];
                $to = [
                    'type' => 'PORT',
                    'id' => (int) $target->id,
                    'ref_type' => 'PORT',
                    'legacy_type' => 'SPLITTER_PORT',
                    'legacy_id' => (int) $target->legacy_id,
                ];
            } else {
                // BOTH
                if ($currentPortNo === 0 && $candidateNo > 0) {
                    $from = [
                        'type' => 'PORT',
                        'id' => (int) $port->id,
                        'ref_type' => 'PORT',
                        'legacy_type' => 'SPLITTER_PORT',
                        'legacy_id' => $legacyPortId,
                    ];
                    $to = [
                        'type' => 'PORT',
                        'id' => (int) $target->id,
                        'ref_type' => 'PORT',
                        'legacy_type' => 'SPLITTER_PORT',
                        'legacy_id' => (int) $target->legacy_id,
                    ];
                } elseif ($currentPortNo > 0 && $candidateNo === 0) {
                    $from = [
                        'type' => 'PORT',
                        'id' => (int) $port->id,
                        'ref_type' => 'PORT',
                        'legacy_type' => 'SPLITTER_PORT',
                        'legacy_id' => $legacyPortId,
                    ];
                    $to = [
                        'type' => 'PORT',
                        'id' => (int) $target->id,
                        'ref_type' => 'PORT',
                        'legacy_type' => 'SPLITTER_PORT',
                        'legacy_id' => (int) $target->legacy_id,
                    ];
                } else {
                    continue;
                }
            }

            if (!$from || !$to || $this->endpointKey($from) !== $this->endpointKey($current)) {
                continue;
            }
            $key = $this->endpointKey($to);
            if (isset($visited[$key])) {
                continue;
            }
            $visited[$key] = true;
            $queue[] = $to;
            $steps[] = [
                'connection_id' => null,
                'connection_type' => 'SPLIT_INTERNAL',
                'box_id' => (int) $port->box_id,
                'from' => $from,
                'to' => $to,
                'notes' => 'Splitter internal fanout',
            ];
        }
    }

    private function cableIdsForNode(Node $node): array
    {
        $type = strtoupper((string) $node->legacy_type);
        $id = (int) $node->legacy_id;
        $endpointIds = Cable::query()
            ->where(function ($query) use ($type, $id) {
                $query->where('a_type', $type)->where('a_id', $id);
            })
            ->orWhere(function ($query) use ($type, $id) {
                $query->where('b_type', $type)->where('b_id', $id);
            })
            ->pluck('id')
            ->map(fn($value) => (int) $value)
            ->values()
            ->all();
        $segmentIds = DB::table('cable_segments')
            ->where(function ($query) use ($type, $id) {
                $query->where('from_type', $type)->where('from_id', $id);
            })
            ->orWhere(function ($query) use ($type, $id) {
                $query->where('to_type', $type)->where('to_id', $id);
            })
            ->pluck('cable_id')
            ->map(fn($value) => (int) $value)
            ->values()
            ->all();
        return array_values(array_unique(array_merge($endpointIds, $segmentIds)));
    }

    private function cableTouchesNode(int $cableId, ?Node $node): bool
    {
        if ($cableId <= 0 || !$node) {
            return false;
        }
        $type = strtoupper((string) $node->legacy_type);
        $id = (int) $node->legacy_id;
        $endpointMatch = Cable::query()
            ->where('id', $cableId)
            ->where(function ($query) use ($type, $id) {
                $query->where(function ($q) use ($type, $id) {
                    $q->where('a_type', $type)->where('a_id', $id);
                })->orWhere(function ($q) use ($type, $id) {
                    $q->where('b_type', $type)->where('b_id', $id);
                });
            })
            ->exists();
        if ($endpointMatch) {
            return true;
        }
        return DB::table('cable_segments')
            ->where('cable_id', $cableId)
            ->where(function ($query) use ($type, $id) {
                $query->where(function ($q) use ($type, $id) {
                    $q->where('from_type', $type)->where('from_id', $id);
                })->orWhere(function ($q) use ($type, $id) {
                    $q->where('to_type', $type)->where('to_id', $id);
                });
            })
            ->exists();
    }

    private function syncBoxesAndPortsForNode(Node $node): Collection
    {
        $type = strtoupper((string) $node->legacy_type);
        $id = (int) $node->legacy_id;
        $query = ManholeClosure::query();
        if ($type === 'TOWER') {
            $query->where('tower_id', $id);
        } elseif ($type === 'MANHOLE') {
            $query->where('manhole_id', $id);
        } elseif ($type === 'BUILDING') {
            $query->where('building_id', $id);
        } else {
            return collect();
        }

        $closures = $query->get(['id', 'name', 'type']);
        foreach ($closures as $closure) {
            $boxType = in_array(strtoupper((string) $closure->type), ['FSB', 'FCSB', 'FSSB', 'FCB', 'FAT'], true)
                ? 'SPLICE_BOX'
                : 'CLOSURE';
            Box::query()->updateOrCreate(
                ['legacy_closure_id' => (int) $closure->id],
                [
                    'node_id' => (int) $node->id,
                    'type' => $boxType,
                    'name' => trim((string) $closure->name) !== '' ? trim((string) $closure->name) : ('BOX-' . $closure->id),
                    'metadata' => ['legacy_closure_type' => strtoupper((string) $closure->type)],
                ],
            );
        }
        $boxes = Box::query()
            ->where('node_id', (int) $node->id)
            ->orderBy('id')
            ->get();
        $this->syncPortsForBoxes($boxes);
        return $boxes;
    }

    private function syncPortsForBoxes(Collection $boxes): void
    {
        $closureIds = $boxes
            ->pluck('legacy_closure_id')
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->values()
            ->all();
        if (!$closureIds) {
            return;
        }
        $boxByClosure = $boxes
            ->mapWithKeys(fn(Box $box) => [(int) ($box->legacy_closure_id ?? 0) => (int) $box->id])
            ->all();

        $splitterPorts = SplitterPort::query()
            ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
            ->whereIn('splitters.closure_id', $closureIds)
            ->get(['splitter_ports.id', 'splitter_ports.port_no', 'splitter_ports.status', 'splitters.id as splitter_id', 'splitters.closure_id']);
        foreach ($splitterPorts as $legacyPort) {
            $closureId = (int) ($legacyPort->closure_id ?? 0);
            $boxId = (int) ($boxByClosure[$closureId] ?? 0);
            if ($boxId <= 0) {
                continue;
            }
            Port::query()->updateOrCreate(
                ['legacy_type' => 'SPLITTER_PORT', 'legacy_id' => (int) $legacyPort->id],
                [
                    'box_id' => $boxId,
                    'device_type' => 'SPLITTER',
                    'role' => (int) ($legacyPort->port_no ?? 0) === 0 ? 'IN' : 'OUT',
                    'port_index' => (int) ($legacyPort->port_no ?? 0),
                    'status' => (string) ($legacyPort->status ?? ''),
                    'metadata' => ['legacy_splitter_id' => (int) ($legacyPort->splitter_id ?? 0)],
                ],
            );
        }
    }

    private function serializeNode(Node $node): array
    {
        return [
            'id' => (int) $node->id,
            'type' => (string) $node->type,
            'name' => (string) $node->name,
            'legacy_type' => (string) $node->legacy_type,
            'legacy_id' => (int) $node->legacy_id,
            'geometry' => $node->geometry,
            'metadata' => $node->metadata,
        ];
    }
}
