<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TraceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RadiusController extends Controller
{
    private const BOX_TYPES = ['FCB', 'FCSB'];

    public function boxes(Request $request, TraceService $trace)
    {
        $closures = DB::table('closures')
            ->leftJoin('buildings', 'buildings.id', '=', 'closures.building_id')
            ->leftJoin('manholes', 'manholes.id', '=', 'closures.manhole_id')
            ->leftJoin('towers', 'towers.id', '=', 'closures.tower_id')
            ->whereIn('closures.type', self::BOX_TYPES)
            ->select(
                'closures.id',
                'closures.name',
                'closures.type',
                'closures.building_id',
                'closures.manhole_id',
                'closures.tower_id',
                'buildings.name as building_name',
                'manholes.name as manhole_name',
                'towers.name as tower_name'
            )
            ->orderBy('closures.id')
            ->get();

        if ($closures->isEmpty()) {
            return response()->json(['boxes' => []]);
        }

        $closureIds = $closures->pluck('id')->all();
        $splittersByClosure = $this->loadSplittersForClosures($closureIds);
        $closureFibers = DB::table('closure_fibers')
            ->join('fibers', 'fibers.id', '=', 'closure_fibers.fiber_id')
            ->whereIn('closure_fibers.closure_id', $closureIds)
            ->select(
                'closure_fibers.closure_id',
                'fibers.id as fiber_id',
                'fibers.cable_id',
                'fibers.fiber_no',
                'fibers.color'
            )
            ->orderBy('fibers.id')
            ->get()
            ->groupBy('closure_id');

        $odfPortIds = [];
        $oltPortIds = [];
        $boxMeta = [];

        foreach ($closures as $closure) {
            $fiber = $closureFibers->get($closure->id)?->first();
            $startType = $fiber ? 'FIBER' : 'CLOSURE';
            $startId = $fiber ? (int) $fiber->fiber_id : (int) $closure->id;

            $odfKey = $trace->nearestNodeOfTypes($startType, $startId, ['ODF_PORT']);
            $oltKey = $trace->nearestNodeOfTypes($startType, $startId, ['OLT_PORT']);

            $odfPortId = $this->parseKeyId($odfKey);
            $oltPortId = $this->parseKeyId($oltKey);

            if ($odfPortId) {
                $odfPortIds[] = $odfPortId;
            }
            if ($oltPortId) {
                $oltPortIds[] = $oltPortId;
            }

            $boxMeta[$closure->id] = [
                'fiber' => $fiber ? [
                    'id' => (int) $fiber->fiber_id,
                    'cable_id' => (int) $fiber->cable_id,
                    'fiber_no' => (int) $fiber->fiber_no,
                    'color' => $fiber->color,
                ] : null,
                'odf_port_id' => $odfPortId,
                'olt_port_id' => $oltPortId,
            ];
        }

        $odfPorts = [];
        if ($odfPortIds) {
            $rows = DB::table('odf_ports')
                ->join('odf_trays', 'odf_trays.id', '=', 'odf_ports.tray_id')
                ->join('odfs', 'odfs.id', '=', 'odf_trays.odf_id')
                ->leftJoin('sites', 'sites.id', '=', 'odfs.site_id')
                ->whereIn('odf_ports.id', array_unique($odfPortIds))
                ->select(
                    'odf_ports.id',
                    'odf_ports.port_no',
                    'odf_ports.status',
                    'odf_trays.tray_no',
                    'odf_trays.id as tray_id',
                    'odfs.id as odf_id',
                    'odfs.name as odf_name',
                    'sites.id as site_id',
                    'sites.name as site_name'
                )
                ->get();
            foreach ($rows as $row) {
                $odfPorts[(int) $row->id] = [
                    'id' => (int) $row->id,
                    'odf_id' => (int) $row->odf_id,
                    'odf_name' => $row->odf_name,
                    'tray_id' => (int) $row->tray_id,
                    'tray_no' => (int) $row->tray_no,
                    'port_no' => (int) $row->port_no,
                    'status' => $row->status,
                    'site_id' => $row->site_id ? (int) $row->site_id : null,
                    'site_name' => $row->site_name,
                ];
            }
        }

        $oltPorts = [];
        if ($oltPortIds) {
            $rows = DB::table('olt_ports')
                ->join('olt_boards', 'olt_boards.id', '=', 'olt_ports.olt_board_id')
                ->join('olts', 'olts.id', '=', 'olt_boards.olt_id')
                ->leftJoin('sites', 'sites.id', '=', 'olts.site_id')
                ->whereIn('olt_ports.id', array_unique($oltPortIds))
                ->select(
                    'olt_ports.id',
                    'olt_ports.port_number',
                    'olt_ports.port_role',
                    'olt_ports.label',
                    'olt_ports.status',
                    'olt_boards.id as board_id',
                    'olt_boards.slot_number',
                    'olt_boards.board_type',
                    'olt_boards.model as board_model',
                    'olt_boards.serial_number',
                    'olts.id as olt_id',
                    'olts.name as olt_name',
                    'olts.vendor',
                    'olts.model as olt_model',
                    'olts.mgmt_ip',
                    'olts.rack',
                    'olts.u_position',
                    'olts.status as olt_status',
                    'sites.id as site_id',
                    'sites.name as site_name'
                )
                ->get();
            foreach ($rows as $row) {
                $oltPorts[(int) $row->id] = [
                    'id' => (int) $row->id,
                    'port_number' => (int) $row->port_number,
                    'port_role' => $row->port_role,
                    'label' => $row->label,
                    'status' => $row->status,
                    'board' => [
                        'id' => (int) $row->board_id,
                        'slot_number' => $row->slot_number === null ? null : (int) $row->slot_number,
                        'board_type' => $row->board_type,
                        'model' => $row->board_model,
                        'serial_number' => $row->serial_number,
                    ],
                    'olt' => [
                        'id' => (int) $row->olt_id,
                        'name' => $row->olt_name,
                        'vendor' => $row->vendor,
                        'model' => $row->olt_model,
                        'mgmt_ip' => $row->mgmt_ip,
                        'rack' => $row->rack,
                        'u_position' => $row->u_position,
                        'status' => $row->olt_status,
                        'site_id' => $row->site_id ? (int) $row->site_id : null,
                        'site_name' => $row->site_name,
                    ],
                ];
            }
        }

        $boxes = $closures->map(function ($closure) use ($boxMeta, $odfPorts, $oltPorts, $splittersByClosure) {
            $meta = $boxMeta[$closure->id] ?? [];
            $odfPort = $meta['odf_port_id'] ? ($odfPorts[$meta['odf_port_id']] ?? null) : null;
            $oltPort = $meta['olt_port_id'] ? ($oltPorts[$meta['olt_port_id']] ?? null) : null;
            $splitters = $splittersByClosure[(int) $closure->id] ?? [];
            $assignedCustomersCount = array_sum(array_map(
                fn(array $splitter) => (int) ($splitter['assigned_customers_count'] ?? 0),
                $splitters,
            ));
            $location = $closure->building_id ? [
                'type' => 'BUILDING',
                'id' => (int) $closure->building_id,
                'name' => $closure->building_name,
            ] : ($closure->tower_id ? [
                'type' => 'TOWER',
                'id' => (int) $closure->tower_id,
                'name' => $closure->tower_name,
            ] : ($closure->manhole_id ? [
                'type' => 'MANHOLE',
                'id' => (int) $closure->manhole_id,
                'name' => $closure->manhole_name,
            ] : null));

            return [
                'id' => (int) $closure->id,
                'name' => $closure->name ?: ('Box-' . $closure->id),
                'type' => $closure->type,
                'location' => $location,
                'fiber' => $meta['fiber'] ?? null,
                'odf_port' => $odfPort,
                'olt_port' => $oltPort,
                'splitters' => $splitters,
                'assigned_customers_count' => $assignedCustomersCount,
            ];
        })->values();

        return response()->json([
            'boxes' => $boxes,
        ]);
    }

    public function syncSplitterCustomers(Request $request)
    {
        $data = $request->validate([
            'assignments' => ['required', 'array', 'min:1'],
            'assignments.*.action' => ['nullable', 'in:attach,detach'],
            'assignments.*.box_id' => ['nullable', 'integer', 'min:1'],
            'assignments.*.box_name' => ['nullable', 'string', 'max:255'],
            'assignments.*.splitter_id' => ['nullable', 'integer', 'min:1'],
            'assignments.*.splitter_port_id' => ['nullable', 'integer', 'min:1'],
            'assignments.*.splitter_port_no' => ['nullable', 'integer', 'min:1'],
            'assignments.*.customer_external_id' => ['nullable', 'string', 'max:120'],
            'assignments.*.customer_name' => ['nullable', 'string', 'max:255'],
            'assignments.*.customer_username' => ['nullable', 'string', 'max:120'],
            'assignments.*.customer_status' => ['nullable', 'string', 'max:30'],
            'assignments.*.customer_assigned_at' => ['nullable', 'date'],
        ]);

        $results = DB::transaction(function () use ($data) {
            $results = [];

            foreach ($data['assignments'] as $index => $assignment) {
                $fieldBase = 'assignments.' . $index;
                $action = strtolower((string) ($assignment['action'] ?? 'attach'));
                $boxId = $this->resolveBoxId($assignment, $fieldBase);
                $port = $this->resolveOutputPort($assignment, $boxId, $fieldBase);

                if ($action === 'attach' && !$this->hasCustomerIdentity($assignment)) {
                    throw ValidationException::withMessages([
                        $fieldBase . '.customer_name' => 'Provide at least one customer identity field when action is attach.',
                    ]);
                }

                $update = [
                    'customer_synced_at' => now(),
                ];

                if ($action === 'detach') {
                    $update['customer_external_id'] = null;
                    $update['customer_name'] = null;
                    $update['customer_username'] = null;
                    $update['customer_status'] = null;
                    $update['customer_assigned_at'] = null;
                    if ((int) $port->port_no > 0 && in_array($port->status, ['used', 'reserved'], true)) {
                        $update['status'] = 'free';
                    }
                } else {
                    $update['customer_external_id'] = $assignment['customer_external_id'] ?? null;
                    $update['customer_name'] = $assignment['customer_name'] ?? null;
                    $update['customer_username'] = $assignment['customer_username'] ?? null;
                    $update['customer_status'] = $assignment['customer_status'] ?? 'active';
                    $update['customer_assigned_at'] = $assignment['customer_assigned_at'] ?? now();
                    if ((int) $port->port_no > 0 && $port->status !== 'input') {
                        $update['status'] = 'used';
                    }
                }

                DB::table('splitter_ports')
                    ->where('id', $port->id)
                    ->update($update);

                $fresh = DB::table('splitter_ports')
                    ->where('id', $port->id)
                    ->first([
                        'id',
                        'splitter_id',
                        'port_no',
                        'status',
                        'customer_external_id',
                        'customer_name',
                        'customer_username',
                        'customer_status',
                        'customer_assigned_at',
                        'customer_synced_at',
                    ]);

                $results[] = [
                    'box_id' => (int) $boxId,
                    'splitter_id' => (int) $fresh->splitter_id,
                    'splitter_port_id' => (int) $fresh->id,
                    'splitter_port_no' => (int) $fresh->port_no,
                    'action' => $action,
                    'status' => $fresh->status,
                    'customer' => [
                        'external_id' => $fresh->customer_external_id,
                        'name' => $fresh->customer_name,
                        'username' => $fresh->customer_username,
                        'status' => $fresh->customer_status,
                        'assigned_at' => $fresh->customer_assigned_at,
                        'synced_at' => $fresh->customer_synced_at,
                    ],
                ];
            }

            return $results;
        });

        return response()->json([
            'ok' => true,
            'updated' => count($results),
            'results' => $results,
        ]);
    }

    public function siteOnus(Request $request)
    {
        $filters = $request->validate([
            'site_id' => ['nullable', 'integer', 'min:1'],
            'only_active' => ['nullable', 'boolean'],
            'only_available_olt_ports' => ['nullable', 'boolean'],
        ]);

        $siteQuery = DB::table('sites')
            ->select('id', 'name', 'type');
        if (!empty($filters['site_id'])) {
            $siteQuery->where('id', (int) $filters['site_id']);
        }

        $sites = $siteQuery
            ->orderBy('id')
            ->get();

        if ($sites->isEmpty()) {
            return response()->json(['sites' => []]);
        }

        $siteIds = $sites->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();
        $onlyActive = !empty($filters['only_active']);
        $onlyAvailableOltPorts = !empty($filters['only_available_olt_ports']);

        $onusQuery = DB::table('onus')
            ->whereIn('site_id', $siteIds);
        if ($onlyActive) {
            $onusQuery->where('status', 'active');
        }

        $onus = $onusQuery
            ->orderBy('site_id')
            ->orderBy('id')
            ->get([
                'id',
                'site_id',
                'name',
                'vendor',
                'model',
                'serial_number',
                'mgmt_ip',
                'rack',
                'u_position',
                'status',
                'notes',
                'created_at',
                'updated_at',
            ]);

        $onuIds = $onus->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        $onuPortsByOnu = [];
        if ($onuIds) {
            $ports = DB::table('onu_ports')
                ->whereIn('onu_id', $onuIds)
                ->orderBy('onu_id')
                ->orderBy('port_number')
                ->get([
                    'id',
                    'onu_id',
                    'port_number',
                    'port_role',
                    'label',
                    'status',
                    'notes',
                ]);

            foreach ($ports as $port) {
                $onuPortsByOnu[(int) $port->onu_id][] = [
                    'id' => (int) $port->id,
                    'port_number' => (int) $port->port_number,
                    'port_role' => $port->port_role,
                    'label' => $port->label,
                    'status' => $port->status,
                    'notes' => $port->notes,
                ];
            }
        }

        $oltPortsBySite = $this->loadOltPortsForSites($siteIds);
        $oltPortIndex = [];
        foreach ($oltPortsBySite as $sitePortRows) {
            foreach ($sitePortRows as $port) {
                $oltPortIndex[(int) $port['id']] = $port;
            }
        }

        $connectionState = $this->loadAttachedOnuOltConnections($onuIds);
        $connectionsByOnuPort = $connectionState['by_onu_port'];
        $occupiedOltPorts = $connectionState['occupied_olt_ports'];

        $onusBySite = [];
        foreach ($onus as $onu) {
            $ports = $onuPortsByOnu[(int) $onu->id] ?? [];
            $portsPayload = [];
            $attached = null;

            foreach ($ports as $port) {
                $connection = $connectionsByOnuPort[(int) $port['id']] ?? null;
                $attachedOltPort = null;
                if (!empty($connection['olt_port_id'])) {
                    $attachedOltPort = $oltPortIndex[(int) $connection['olt_port_id']] ?? null;
                }

                $portPayload = array_merge($port, [
                    'attached_connection_id' => $connection['connection_id'] ?? null,
                    'attached_olt_port_id' => $connection['olt_port_id'] ?? null,
                    'attached_olt_port' => $attachedOltPort,
                ]);

                if ($attached === null && $attachedOltPort) {
                    $attached = [
                        'connection_id' => $connection['connection_id'] ?? null,
                        'onu_port_id' => (int) $port['id'],
                        'onu_port_number' => (int) $port['port_number'],
                        'olt_port_id' => (int) $attachedOltPort['id'],
                        'olt_port' => $attachedOltPort,
                    ];
                }

                $portsPayload[] = $portPayload;
            }

            $onusBySite[(int) $onu->site_id][] = [
                'id' => (int) $onu->id,
                'site_id' => (int) $onu->site_id,
                'name' => $onu->name ?: ('ONU-' . $onu->id),
                'vendor' => $onu->vendor,
                'model' => $onu->model,
                'serial_number' => $onu->serial_number,
                'mgmt_ip' => $onu->mgmt_ip,
                'rack' => $onu->rack,
                'u_position' => $onu->u_position,
                'status' => $onu->status,
                'notes' => $onu->notes,
                'created_at' => $onu->created_at,
                'updated_at' => $onu->updated_at,
                'ports' => $portsPayload,
                'attached' => $attached,
            ];
        }

        $sitePayload = [];
        foreach ($sites as $site) {
            $siteId = (int) $site->id;
            $rawOltPorts = $oltPortsBySite[$siteId] ?? [];
            $oltPortsPayload = [];

            foreach ($rawOltPorts as $port) {
                $occupiedByOnuPortId = $occupiedOltPorts[(int) $port['id']] ?? null;
                if ($onlyAvailableOltPorts && $occupiedByOnuPortId) {
                    continue;
                }

                $port['occupied_by_onu_port_id'] = $occupiedByOnuPortId;
                $port['is_available_for_attach'] = $occupiedByOnuPortId === null;
                $oltPortsPayload[] = $port;
            }

            $sitePayload[] = [
                'id' => $siteId,
                'name' => $site->name ?: ('Site-' . $siteId),
                'type' => $site->type,
                'onus' => $onusBySite[$siteId] ?? [],
                'olt_ports' => array_values($oltPortsPayload),
            ];
        }

        $sitePayload = array_values(array_filter($sitePayload, function (array $siteNode): bool {
            return !empty($siteNode['onus']) || !empty($siteNode['olt_ports']);
        }));

        return response()->json([
            'sites' => $sitePayload,
        ]);
    }

    public function syncSiteOnuAttachments(Request $request)
    {
        $data = $request->validate([
            'assignments' => ['required', 'array', 'min:1'],
            'assignments.*.action' => ['nullable', 'in:attach,detach'],
            'assignments.*.site_id' => ['nullable', 'integer', 'min:1'],
            'assignments.*.onu_id' => ['nullable', 'integer', 'min:1'],
            'assignments.*.onu_name' => ['nullable', 'string', 'max:100'],
            'assignments.*.onu_port_id' => ['nullable', 'integer', 'min:1'],
            'assignments.*.onu_port_number' => ['nullable', 'integer', 'min:1'],
            'assignments.*.onu_serial_number' => ['nullable', 'string', 'max:120'],
            'assignments.*.olt_port_id' => ['nullable', 'integer', 'min:1'],
            'assignments.*.olt_id' => ['nullable', 'integer', 'min:1'],
            'assignments.*.olt_mgmt_ip' => ['nullable', 'string', 'max:50'],
            'assignments.*.frame_number' => ['nullable', 'integer', 'min:0', 'max:999'],
            'assignments.*.slot_number' => ['nullable', 'integer', 'min:0', 'max:999'],
            'assignments.*.port_number' => ['nullable', 'integer', 'min:1', 'max:4096'],
            'assignments.*.note' => ['nullable', 'string', 'max:2000'],
            'assignments.*.synced_at' => ['nullable', 'date'],
        ]);

        $results = DB::transaction(function () use ($data) {
            $results = [];

            foreach ($data['assignments'] as $index => $assignment) {
                $fieldBase = 'assignments.' . $index;
                $action = strtolower((string) ($assignment['action'] ?? 'attach'));
                $syncedAt = $assignment['synced_at'] ?? now();

                $onu = $this->resolveOnuForRadius($assignment, $fieldBase);
                $onuPort = $this->resolveOnuPortForRadius($assignment, $onu, $fieldBase);

                $serialNumber = null;
                if (array_key_exists('onu_serial_number', $assignment)) {
                    $serialNumber = trim((string) $assignment['onu_serial_number']);
                    if ($serialNumber === '') {
                        $serialNumber = null;
                    }
                }

                if ($action === 'detach') {
                    $resolvedOltPort = $this->resolveOltPortForRadius(
                        $assignment,
                        (int) $onu->site_id,
                        $fieldBase,
                        true,
                    );

                    $connections = $this->findOnuOltConnectionsForOnuPort((int) $onuPort->id);
                    $deleted = 0;
                    $detachedOltPortIds = [];

                    foreach ($connections as $connection) {
                        if ($resolvedOltPort && (int) $connection['olt_port_id'] !== (int) $resolvedOltPort->id) {
                            continue;
                        }

                        DB::table('connections')
                            ->where('id', (int) $connection['connection_id'])
                            ->delete();

                        $deleted++;
                        $detachedOltPortIds[] = (int) $connection['olt_port_id'];
                    }

                    $onuUpdate = ['updated_at' => $syncedAt];
                    if (array_key_exists('onu_serial_number', $assignment)) {
                        $onuUpdate['serial_number'] = $serialNumber;
                    }
                    DB::table('onus')
                        ->where('id', (int) $onu->id)
                        ->update($onuUpdate);

                    $results[] = [
                        'action' => 'detach',
                        'site_id' => (int) $onu->site_id,
                        'onu_id' => (int) $onu->id,
                        'onu_name' => $onu->name,
                        'onu_port_id' => (int) $onuPort->id,
                        'onu_port_number' => (int) $onuPort->port_number,
                        'detached_connections' => $deleted,
                        'detached_olt_port_ids' => array_values(array_unique($detachedOltPortIds)),
                        'serial_number' => array_key_exists('onu_serial_number', $assignment)
                            ? $serialNumber
                            : $onu->serial_number,
                        'synced_at' => $syncedAt,
                    ];

                    continue;
                }

                $oltPort = $this->resolveOltPortForRadius(
                    $assignment,
                    (int) $onu->site_id,
                    $fieldBase,
                    false,
                );

                $occupiedBy = $this->findOnuOltConnectionForOltPort((int) $oltPort->id);
                if ($occupiedBy && (int) $occupiedBy['onu_port_id'] !== (int) $onuPort->id) {
                    throw ValidationException::withMessages([
                        $fieldBase . '.olt_port_id' => 'OLT port is already attached to another ONU port.',
                    ]);
                }

                $connectionsForOnu = $this->findOnuOltConnectionsForOnuPort((int) $onuPort->id);
                $existingPair = null;
                foreach ($connectionsForOnu as $connection) {
                    if ((int) $connection['olt_port_id'] === (int) $oltPort->id) {
                        $existingPair = $connection;
                        continue;
                    }

                    DB::table('connections')
                        ->where('id', (int) $connection['connection_id'])
                        ->delete();
                }

                $note = array_key_exists('note', $assignment)
                    ? trim((string) ($assignment['note'] ?? ''))
                    : null;
                if ($note === '') {
                    $note = null;
                }

                if ($existingPair) {
                    $update = [
                        'updated_at' => $syncedAt,
                    ];
                    if (array_key_exists('note', $assignment)) {
                        $update['note'] = $note;
                    }
                    DB::table('connections')
                        ->where('id', (int) $existingPair['connection_id'])
                        ->update($update);

                    $connectionId = (int) $existingPair['connection_id'];
                } else {
                    [$aType, $aId, $bType, $bId] = $this->canonicalizeConnectionPair(
                        'ONU_PORT',
                        (int) $onuPort->id,
                        'OLT_PORT',
                        (int) $oltPort->id,
                    );

                    $connectionId = (int) DB::table('connections')->insertGetId([
                        'a_type' => $aType,
                        'a_id' => $aId,
                        'b_type' => $bType,
                        'b_id' => $bId,
                        'note' => $note,
                        'color' => null,
                        'created_at' => $syncedAt,
                        'updated_at' => $syncedAt,
                    ]);
                }

                $onuUpdate = ['updated_at' => $syncedAt];
                if (array_key_exists('onu_serial_number', $assignment)) {
                    $onuUpdate['serial_number'] = $serialNumber;
                }
                DB::table('onus')
                    ->where('id', (int) $onu->id)
                    ->update($onuUpdate);

                $results[] = [
                    'action' => 'attach',
                    'connection_id' => $connectionId,
                    'site_id' => (int) $onu->site_id,
                    'onu_id' => (int) $onu->id,
                    'onu_name' => $onu->name,
                    'onu_port_id' => (int) $onuPort->id,
                    'onu_port_number' => (int) $onuPort->port_number,
                    'olt_port_id' => (int) $oltPort->id,
                    'olt_port_number' => (int) $oltPort->port_number,
                    'slot_number' => $oltPort->slot_number === null ? null : (int) $oltPort->slot_number,
                    'frame_number' => 0,
                    'olt' => [
                        'id' => (int) $oltPort->olt_id,
                        'name' => $oltPort->olt_name,
                        'mgmt_ip' => $oltPort->mgmt_ip,
                    ],
                    'serial_number' => array_key_exists('onu_serial_number', $assignment)
                        ? $serialNumber
                        : $onu->serial_number,
                    'note' => $note,
                    'synced_at' => $syncedAt,
                ];
            }

            return $results;
        });

        return response()->json([
            'ok' => true,
            'updated' => count($results),
            'results' => $results,
        ]);
    }

    private function loadOltPortsForSites(array $siteIds): array
    {
        if (!$siteIds) {
            return [];
        }

        $rows = DB::table('olt_ports')
            ->join('olt_boards', 'olt_boards.id', '=', 'olt_ports.olt_board_id')
            ->join('olts', 'olts.id', '=', 'olt_boards.olt_id')
            ->leftJoin('sites', 'sites.id', '=', 'olts.site_id')
            ->whereIn('olts.site_id', $siteIds)
            ->orderBy('olts.site_id')
            ->orderBy('olts.id')
            ->orderBy('olt_boards.slot_number')
            ->orderBy('olt_ports.port_number')
            ->get([
                'olt_ports.id',
                'olt_ports.port_number',
                'olt_ports.port_role',
                'olt_ports.label',
                'olt_ports.status',
                'olt_boards.id as board_id',
                'olt_boards.slot_number',
                'olt_boards.board_type',
                'olt_boards.model as board_model',
                'olt_boards.serial_number',
                'olts.id as olt_id',
                'olts.name as olt_name',
                'olts.vendor',
                'olts.model as olt_model',
                'olts.mgmt_ip',
                'olts.rack',
                'olts.u_position',
                'olts.status as olt_status',
                'sites.id as site_id',
                'sites.name as site_name',
            ]);

        $portsBySite = [];
        foreach ($rows as $row) {
            $siteId = $row->site_id ? (int) $row->site_id : null;
            if (!$siteId) {
                continue;
            }

            $portsBySite[$siteId][] = [
                'id' => (int) $row->id,
                'frame_number' => 0,
                'slot_number' => $row->slot_number === null ? null : (int) $row->slot_number,
                'port_number' => (int) $row->port_number,
                'port_role' => $row->port_role,
                'label' => $row->label,
                'status' => $row->status,
                'board' => [
                    'id' => (int) $row->board_id,
                    'slot_number' => $row->slot_number === null ? null : (int) $row->slot_number,
                    'board_type' => $row->board_type,
                    'model' => $row->board_model,
                    'serial_number' => $row->serial_number,
                ],
                'olt' => [
                    'id' => (int) $row->olt_id,
                    'name' => $row->olt_name,
                    'vendor' => $row->vendor,
                    'model' => $row->olt_model,
                    'mgmt_ip' => $row->mgmt_ip,
                    'rack' => $row->rack,
                    'u_position' => $row->u_position,
                    'status' => $row->olt_status,
                    'site_id' => $siteId,
                    'site_name' => $row->site_name,
                ],
            ];
        }

        return $portsBySite;
    }

    private function loadAttachedOnuOltConnections(array $onuIds): array
    {
        if (!$onuIds) {
            return [
                'by_onu_port' => [],
                'occupied_olt_ports' => [],
            ];
        }

        $onuPortIds = DB::table('onu_ports')
            ->whereIn('onu_id', $onuIds)
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        if (!$onuPortIds) {
            return [
                'by_onu_port' => [],
                'occupied_olt_ports' => [],
            ];
        }

        $rows = DB::table('connections')
            ->where(function ($query) use ($onuPortIds) {
                $query->where(function ($q) use ($onuPortIds) {
                    $q->where('a_type', 'ONU_PORT')
                        ->whereIn('a_id', $onuPortIds)
                        ->where('b_type', 'OLT_PORT');
                })->orWhere(function ($q) use ($onuPortIds) {
                    $q->where('b_type', 'ONU_PORT')
                        ->whereIn('b_id', $onuPortIds)
                        ->where('a_type', 'OLT_PORT');
                });
            })
            ->orderByDesc('id')
            ->get([
                'id',
                'a_type',
                'a_id',
                'b_type',
                'b_id',
                'note',
                'created_at',
                'updated_at',
            ]);

        $byOnuPort = [];
        $occupiedOltPorts = [];

        foreach ($rows as $row) {
            $decoded = $this->decodeOnuOltConnection($row);
            if (!$decoded) {
                continue;
            }

            $onuPortId = (int) $decoded['onu_port_id'];
            $oltPortId = (int) $decoded['olt_port_id'];

            if (!isset($byOnuPort[$onuPortId])) {
                $byOnuPort[$onuPortId] = [
                    'connection_id' => (int) $row->id,
                    'onu_port_id' => $onuPortId,
                    'olt_port_id' => $oltPortId,
                    'note' => $row->note,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ];
            }

            if (!isset($occupiedOltPorts[$oltPortId])) {
                $occupiedOltPorts[$oltPortId] = $onuPortId;
            }
        }

        return [
            'by_onu_port' => $byOnuPort,
            'occupied_olt_ports' => $occupiedOltPorts,
        ];
    }

    private function resolveOnuForRadius(array $assignment, string $fieldBase): object
    {
        $onuId = isset($assignment['onu_id']) ? (int) $assignment['onu_id'] : null;
        $siteId = isset($assignment['site_id']) ? (int) $assignment['site_id'] : null;
        $onuName = trim((string) ($assignment['onu_name'] ?? ''));

        if (!$onuId && $onuName === '') {
            throw ValidationException::withMessages([
                $fieldBase . '.onu_id' => 'Either onu_id or onu_name is required.',
            ]);
        }

        if ($onuId) {
            $query = DB::table('onus')
                ->where('id', $onuId);
            if ($siteId) {
                $query->where('site_id', $siteId);
            }

            $onu = $query->first([
                'id',
                'site_id',
                'name',
                'serial_number',
                'status',
                'updated_at',
            ]);

            if (!$onu) {
                throw ValidationException::withMessages([
                    $fieldBase . '.onu_id' => 'ONU not found for the provided criteria.',
                ]);
            }

            return $onu;
        }

        $query = DB::table('onus')
            ->where('name', $onuName);
        if ($siteId) {
            $query->where('site_id', $siteId);
        }

        $matches = $query
            ->orderBy('id')
            ->get([
                'id',
                'site_id',
                'name',
                'serial_number',
                'status',
                'updated_at',
            ]);

        if ($matches->isEmpty()) {
            throw ValidationException::withMessages([
                $fieldBase . '.onu_name' => 'ONU name was not found.',
            ]);
        }
        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                $fieldBase . '.onu_name' => 'ONU name is not unique. Use onu_id instead.',
            ]);
        }

        return $matches->first();
    }

    private function resolveOnuPortForRadius(array $assignment, object $onu, string $fieldBase): object
    {
        $portId = isset($assignment['onu_port_id']) ? (int) $assignment['onu_port_id'] : null;
        $portNumber = isset($assignment['onu_port_number']) ? (int) $assignment['onu_port_number'] : null;

        if ($portId) {
            $port = DB::table('onu_ports')
                ->where('id', $portId)
                ->where('onu_id', (int) $onu->id)
                ->first([
                    'id',
                    'onu_id',
                    'port_number',
                    'port_role',
                    'status',
                    'label',
                ]);

            if (!$port) {
                throw ValidationException::withMessages([
                    $fieldBase . '.onu_port_id' => 'ONU port was not found for this ONU.',
                ]);
            }

            return $port;
        }

        if ($portNumber) {
            $port = DB::table('onu_ports')
                ->where('onu_id', (int) $onu->id)
                ->where('port_number', $portNumber)
                ->first([
                    'id',
                    'onu_id',
                    'port_number',
                    'port_role',
                    'status',
                    'label',
                ]);

            if (!$port) {
                throw ValidationException::withMessages([
                    $fieldBase . '.onu_port_number' => 'ONU port number was not found on this ONU.',
                ]);
            }

            return $port;
        }

        $allPorts = DB::table('onu_ports')
            ->where('onu_id', (int) $onu->id)
            ->orderBy('port_number')
            ->get([
                'id',
                'onu_id',
                'port_number',
                'port_role',
                'status',
                'label',
            ]);

        if ($allPorts->isEmpty()) {
            throw ValidationException::withMessages([
                $fieldBase . '.onu_port_id' => 'This ONU has no ports.',
            ]);
        }

        $ponPorts = $allPorts
            ->filter(function ($port): bool {
                return strtoupper((string) ($port->port_role ?? '')) === 'PON';
            })
            ->values();

        $candidatePorts = $ponPorts->isNotEmpty() ? $ponPorts : $allPorts;
        if ($candidatePorts->count() > 1) {
            throw ValidationException::withMessages([
                $fieldBase . '.onu_port_id' => 'This ONU has multiple ports. Provide onu_port_id or onu_port_number.',
            ]);
        }

        return $candidatePorts->first();
    }

    private function resolveOltPortForRadius(
        array $assignment,
        int $siteId,
        string $fieldBase,
        bool $allowEmptyReference
    ): ?object {
        $hasReference = !empty($assignment['olt_port_id'])
            || !empty($assignment['olt_id'])
            || !empty($assignment['olt_mgmt_ip'])
            || !empty($assignment['port_number'])
            || array_key_exists('slot_number', $assignment)
            || array_key_exists('frame_number', $assignment);

        if (!$hasReference) {
            if ($allowEmptyReference) {
                return null;
            }

            throw ValidationException::withMessages([
                $fieldBase . '.olt_port_id' => 'Provide OLT endpoint reference (olt_port_id or olt_mgmt_ip/olt_id + slot/frame + port_number).',
            ]);
        }

        $baseQuery = DB::table('olt_ports')
            ->join('olt_boards', 'olt_boards.id', '=', 'olt_ports.olt_board_id')
            ->join('olts', 'olts.id', '=', 'olt_boards.olt_id')
            ->where('olts.site_id', $siteId)
            ->select(
                'olt_ports.id',
                'olt_ports.port_number',
                'olt_ports.port_role',
                'olt_ports.status',
                'olt_ports.label',
                'olt_boards.slot_number',
                'olts.id as olt_id',
                'olts.name as olt_name',
                'olts.mgmt_ip'
            );

        $oltPortId = isset($assignment['olt_port_id']) ? (int) $assignment['olt_port_id'] : null;
        if ($oltPortId) {
            $port = (clone $baseQuery)
                ->where('olt_ports.id', $oltPortId)
                ->first();

            if (!$port) {
                throw ValidationException::withMessages([
                    $fieldBase . '.olt_port_id' => 'OLT port was not found in the ONU site.',
                ]);
            }

            return $port;
        }

        $oltId = isset($assignment['olt_id']) ? (int) $assignment['olt_id'] : null;
        $oltMgmtIp = trim((string) ($assignment['olt_mgmt_ip'] ?? ''));
        $portNumber = isset($assignment['port_number']) ? (int) $assignment['port_number'] : null;
        $slotNumber = array_key_exists('slot_number', $assignment)
            ? (int) $assignment['slot_number']
            : (array_key_exists('frame_number', $assignment) ? (int) $assignment['frame_number'] : null);

        if (!$portNumber) {
            throw ValidationException::withMessages([
                $fieldBase . '.port_number' => 'port_number is required when olt_port_id is not provided.',
            ]);
        }

        $query = (clone $baseQuery)
            ->where('olt_ports.port_number', $portNumber);

        if ($slotNumber !== null) {
            $query->where('olt_boards.slot_number', $slotNumber);
        }

        if ($oltId) {
            $query->where('olts.id', $oltId);
        } elseif ($oltMgmtIp !== '') {
            $query->where('olts.mgmt_ip', $oltMgmtIp);
        }

        $matches = $query
            ->orderBy('olts.id')
            ->orderBy('olt_boards.slot_number')
            ->orderBy('olt_ports.port_number')
            ->get();

        if ($matches->isEmpty()) {
            throw ValidationException::withMessages([
                $fieldBase . '.olt_port_id' => 'OLT port could not be resolved using the provided endpoint data.',
            ]);
        }
        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                $fieldBase . '.olt_port_id' => 'OLT endpoint reference is ambiguous. Provide olt_port_id or add olt_id/olt_mgmt_ip and slot/frame.',
            ]);
        }

        return $matches->first();
    }

    private function findOnuOltConnectionsForOnuPort(int $onuPortId): array
    {
        $rows = DB::table('connections')
            ->where(function ($query) use ($onuPortId) {
                $query->where(function ($q) use ($onuPortId) {
                    $q->where('a_type', 'ONU_PORT')
                        ->where('a_id', $onuPortId)
                        ->where('b_type', 'OLT_PORT');
                })->orWhere(function ($q) use ($onuPortId) {
                    $q->where('b_type', 'ONU_PORT')
                        ->where('b_id', $onuPortId)
                        ->where('a_type', 'OLT_PORT');
                });
            })
            ->orderByDesc('id')
            ->get([
                'id',
                'a_type',
                'a_id',
                'b_type',
                'b_id',
            ]);

        $connections = [];
        foreach ($rows as $row) {
            $decoded = $this->decodeOnuOltConnection($row);
            if (!$decoded) {
                continue;
            }
            $connections[] = [
                'connection_id' => (int) $row->id,
                'onu_port_id' => (int) $decoded['onu_port_id'],
                'olt_port_id' => (int) $decoded['olt_port_id'],
            ];
        }

        return $connections;
    }

    private function findOnuOltConnectionForOltPort(int $oltPortId): ?array
    {
        $row = DB::table('connections')
            ->where(function ($query) use ($oltPortId) {
                $query->where(function ($q) use ($oltPortId) {
                    $q->where('a_type', 'OLT_PORT')
                        ->where('a_id', $oltPortId)
                        ->where('b_type', 'ONU_PORT');
                })->orWhere(function ($q) use ($oltPortId) {
                    $q->where('b_type', 'OLT_PORT')
                        ->where('b_id', $oltPortId)
                        ->where('a_type', 'ONU_PORT');
                });
            })
            ->orderByDesc('id')
            ->first([
                'id',
                'a_type',
                'a_id',
                'b_type',
                'b_id',
            ]);

        if (!$row) {
            return null;
        }

        $decoded = $this->decodeOnuOltConnection($row);
        if (!$decoded) {
            return null;
        }

        return [
            'connection_id' => (int) $row->id,
            'onu_port_id' => (int) $decoded['onu_port_id'],
            'olt_port_id' => (int) $decoded['olt_port_id'],
        ];
    }

    private function decodeOnuOltConnection(object $row): ?array
    {
        $aType = strtoupper((string) $row->a_type);
        $bType = strtoupper((string) $row->b_type);

        if ($aType === 'ONU_PORT' && $bType === 'OLT_PORT') {
            return [
                'onu_port_id' => (int) $row->a_id,
                'olt_port_id' => (int) $row->b_id,
            ];
        }

        if ($aType === 'OLT_PORT' && $bType === 'ONU_PORT') {
            return [
                'onu_port_id' => (int) $row->b_id,
                'olt_port_id' => (int) $row->a_id,
            ];
        }

        return null;
    }

    private function canonicalizeConnectionPair(string $aType, int $aId, string $bType, int $bId): array
    {
        $aType = strtoupper($aType);
        $bType = strtoupper($bType);
        $aKey = $aType . ':' . $aId;
        $bKey = $bType . ':' . $bId;

        if (strcmp($aKey, $bKey) <= 0) {
            return [$aType, $aId, $bType, $bId];
        }

        return [$bType, $bId, $aType, $aId];
    }

    private function parseKeyId(?string $key): ?int
    {
        if (!$key) {
            return null;
        }
        $parts = explode(':', $key, 2);
        if (count($parts) < 2) {
            return null;
        }
        return (int) $parts[1];
    }

    private function hasCustomerIdentity(array $assignment): bool
    {
        foreach (['customer_external_id', 'customer_name', 'customer_username'] as $key) {
            if (!empty($assignment[$key])) {
                return true;
            }
        }
        return false;
    }

    private function resolveBoxId(array $assignment, string $fieldBase): int
    {
        $boxId = $assignment['box_id'] ?? null;
        $boxName = trim((string) ($assignment['box_name'] ?? ''));

        if (!$boxId && $boxName === '') {
            throw ValidationException::withMessages([
                $fieldBase . '.box_id' => 'Either box_id or box_name is required.',
            ]);
        }

        if ($boxId) {
            $exists = DB::table('closures')
                ->where('id', (int) $boxId)
                ->whereIn('type', self::BOX_TYPES)
                ->exists();
            if (!$exists) {
                throw ValidationException::withMessages([
                    $fieldBase . '.box_id' => 'Box not found or is not a customer box (FCB/FCSB).',
                ]);
            }
            return (int) $boxId;
        }

        $matches = DB::table('closures')
            ->where('name', $boxName)
            ->whereIn('type', self::BOX_TYPES)
            ->pluck('id')
            ->all();

        if (!$matches) {
            throw ValidationException::withMessages([
                $fieldBase . '.box_name' => 'Box name was not found.',
            ]);
        }
        if (count($matches) > 1) {
            throw ValidationException::withMessages([
                $fieldBase . '.box_name' => 'Box name is not unique. Use box_id instead.',
            ]);
        }

        return (int) $matches[0];
    }

    private function resolveOutputPort(array $assignment, int $boxId, string $fieldBase): object
    {
        $splitterId = isset($assignment['splitter_id']) ? (int) $assignment['splitter_id'] : null;
        $portId = isset($assignment['splitter_port_id']) ? (int) $assignment['splitter_port_id'] : null;
        $portNo = isset($assignment['splitter_port_no']) ? (int) $assignment['splitter_port_no'] : null;

        if (!$portId && !$portNo) {
            throw ValidationException::withMessages([
                $fieldBase . '.splitter_port_id' => 'Either splitter_port_id or splitter_port_no is required.',
            ]);
        }

        if ($portId) {
            $query = DB::table('splitter_ports')
                ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
                ->join('closures', 'closures.id', '=', 'splitters.closure_id')
                ->where('splitter_ports.id', $portId)
                ->where('closures.id', $boxId)
                ->whereIn('closures.type', self::BOX_TYPES);

            if ($splitterId) {
                $query->where('splitters.id', $splitterId);
            }

            $port = $query->first([
                'splitter_ports.id',
                'splitter_ports.splitter_id',
                'splitter_ports.port_no',
                'splitter_ports.status',
            ]);

            if (!$port) {
                throw ValidationException::withMessages([
                    $fieldBase . '.splitter_port_id' => 'Splitter port was not found in the provided box/splitter.',
                ]);
            }
            if ((int) $port->port_no <= 0) {
                throw ValidationException::withMessages([
                    $fieldBase . '.splitter_port_no' => 'Customer must be attached to an output splitter port (1..N).',
                ]);
            }

            return $port;
        }

        if ($portNo <= 0) {
            throw ValidationException::withMessages([
                $fieldBase . '.splitter_port_no' => 'splitter_port_no must be greater than 0.',
            ]);
        }

        if (!$splitterId) {
            $splitterIds = DB::table('splitters')
                ->where('closure_id', $boxId)
                ->pluck('id')
                ->all();
            if (!$splitterIds) {
                throw ValidationException::withMessages([
                    $fieldBase . '.splitter_id' => 'No splitters found in this box.',
                ]);
            }
            if (count($splitterIds) > 1) {
                throw ValidationException::withMessages([
                    $fieldBase . '.splitter_id' => 'This box has multiple splitters. splitter_id is required.',
                ]);
            }
            $splitterId = (int) $splitterIds[0];
        } else {
            $splitterExists = DB::table('splitters')
                ->where('id', $splitterId)
                ->where('closure_id', $boxId)
                ->exists();
            if (!$splitterExists) {
                throw ValidationException::withMessages([
                    $fieldBase . '.splitter_id' => 'Splitter does not belong to the provided box.',
                ]);
            }
        }

        $port = DB::table('splitter_ports')
            ->where('splitter_id', $splitterId)
            ->where('port_no', $portNo)
            ->first([
                'id',
                'splitter_id',
                'port_no',
                'status',
            ]);

        if (!$port) {
            throw ValidationException::withMessages([
                $fieldBase . '.splitter_port_no' => 'Port number was not found on this splitter.',
            ]);
        }

        return $port;
    }

    private function loadSplittersForClosures(array $closureIds): array
    {
        if (!$closureIds) {
            return [];
        }

        $splitterRows = DB::table('splitters')
            ->whereIn('closure_id', $closureIds)
            ->orderBy('id')
            ->get(['id', 'closure_id', 'ratio', 'in_port_label']);

        if ($splitterRows->isEmpty()) {
            return [];
        }

        $splitterIds = $splitterRows->pluck('id')->all();
        $portRows = DB::table('splitter_ports')
            ->whereIn('splitter_id', $splitterIds)
            ->orderBy('port_no')
            ->get([
                'id',
                'splitter_id',
                'port_no',
                'status',
                'customer_external_id',
                'customer_name',
                'customer_username',
                'customer_status',
                'customer_assigned_at',
                'customer_synced_at',
            ]);

        $portsBySplitter = [];
        foreach ($portRows as $port) {
            $portsBySplitter[(int) $port->splitter_id][] = [
                'id' => (int) $port->id,
                'port_no' => (int) $port->port_no,
                'status' => $port->status,
                'customer' => [
                    'external_id' => $port->customer_external_id,
                    'name' => $port->customer_name,
                    'username' => $port->customer_username,
                    'status' => $port->customer_status,
                    'assigned_at' => $port->customer_assigned_at,
                    'synced_at' => $port->customer_synced_at,
                ],
            ];
        }

        $splittersByClosure = [];
        foreach ($splitterRows as $splitter) {
            $ports = $portsBySplitter[(int) $splitter->id] ?? [];
            $assignedCustomersCount = count(array_filter($ports, function (array $port): bool {
                if (($port['port_no'] ?? 0) <= 0) {
                    return false;
                }
                $customer = $port['customer'] ?? [];
                return !empty($customer['name']) || !empty($customer['username']) || !empty($customer['external_id']);
            }));

            $splittersByClosure[(int) $splitter->closure_id][] = [
                'id' => (int) $splitter->id,
                'ratio' => $splitter->ratio,
                'in_port_label' => $splitter->in_port_label,
                'assigned_customers_count' => $assignedCustomersCount,
                'ports' => $ports,
            ];
        }

        return $splittersByClosure;
    }
}
