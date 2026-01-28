<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TraceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RadiusController extends Controller
{
    public function boxes(Request $request, TraceService $trace)
    {
        $types = ['FCB', 'FCSB'];
        $closures = DB::table('closures')
            ->leftJoin('buildings', 'buildings.id', '=', 'closures.building_id')
            ->leftJoin('manholes', 'manholes.id', '=', 'closures.manhole_id')
            ->leftJoin('towers', 'towers.id', '=', 'closures.tower_id')
            ->whereIn('closures.type', $types)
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

        $boxes = $closures->map(function ($closure) use ($boxMeta, $odfPorts, $oltPorts) {
            $meta = $boxMeta[$closure->id] ?? [];
            $odfPort = $meta['odf_port_id'] ? ($odfPorts[$meta['odf_port_id']] ?? null) : null;
            $oltPort = $meta['olt_port_id'] ? ($oltPorts[$meta['olt_port_id']] ?? null) : null;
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
            ];
        })->values();

        return response()->json([
            'boxes' => $boxes,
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
}
