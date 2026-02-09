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
