<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Cable;
use App\Models\Connection;
use App\Models\Site;
use App\Support\AssetName;
use App\Support\Gis;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SiteController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255', Rule::unique('sites', 'name')],
            'type' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:2000'],
            'lng'  => ['required', 'numeric'],
            'lat'  => ['required', 'numeric'],
        ], [
            'lng.required' => 'lng is required',
            'lng.numeric' => 'lng must be numeric',
            'lat.required' => 'lat is required',
            'lat.numeric' => 'lat must be numeric',
        ]);

        $lng = (float)$data['lng'];
        $lat = (float)$data['lat'];

        $site = new Site();
        $providedName = trim((string) ($data['name'] ?? ''));
        $site->name = $providedName !== ''
            ? $providedName
            : AssetName::nextUniqueForTable('sites', 'SITE');
        $site->type = $data['type'] ?? 'SITE';
        $site->description = $data['description'] ?? null;

        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            // SRID 4326 (WGS84), store as PostGIS geometry(Point,4326)
            $site->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt($lng, $lat) . "', 4326)");
        } else {
            $site->lng = $lng;
            $site->lat = $lat;
        }

        $site->save();

        return response()->json([
            'id' => $site->id,
            'ok' => true,
        ]);
    }

    public function show(Site $site)
    {
        $site->load(['odfs.trays.ports', 'olts.boards.ports', 'onus.ports']);
        $cables = Cable::query()
            ->where(function ($query) use ($site) {
                $query->where('a_type', 'SITE')
                    ->where('a_id', $site->id);
            })
            ->orWhere(function ($query) use ($site) {
                $query->where('b_type', 'SITE')
                    ->where('b_id', $site->id);
            })
            ->with([
                'fibers' => fn($query) => $query
                    ->orderBy('fiber_no')
                    ->with('tube'),
            ])
            ->orderBy('id')
            ->get();

        $odfPortIds = DB::table('odf_ports')
            ->join('odf_trays', 'odf_trays.id', '=', 'odf_ports.tray_id')
            ->join('odfs', 'odfs.id', '=', 'odf_trays.odf_id')
            ->where('odfs.site_id', $site->id)
            ->pluck('odf_ports.id')
            ->all();

        $oltPortIds = DB::table('olt_ports')
            ->join('olt_boards', 'olt_boards.id', '=', 'olt_ports.olt_board_id')
            ->join('olts', 'olts.id', '=', 'olt_boards.olt_id')
            ->where('olts.site_id', $site->id)
            ->pluck('olt_ports.id')
            ->all();

        $onuPortIds = DB::table('onu_ports')
            ->join('onus', 'onus.id', '=', 'onu_ports.onu_id')
            ->where('onus.site_id', $site->id)
            ->pluck('onu_ports.id')
            ->all();

        $fiberIds = $cables
            ->flatMap(fn($cable) => $cable->fibers->pluck('id'))
            ->unique()
            ->values()
            ->all();
        $fiberClosureRows = $fiberIds
            ? DB::table('closure_fibers')
                ->whereIn('fiber_id', $fiberIds)
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get(['fiber_id', 'closure_id'])
            : collect();
        $fiberClosureMap = [];
        $fiberClosureIdsMap = [];
        foreach ($fiberClosureRows as $row) {
            $fiberId = (int) $row->fiber_id;
            $closureId = (int) $row->closure_id;
            if (!isset($fiberClosureMap[$fiberId])) {
                $fiberClosureMap[$fiberId] = $closureId;
            }
            if (!isset($fiberClosureIdsMap[$fiberId])) {
                $fiberClosureIdsMap[$fiberId] = [];
            }
            if (!in_array($closureId, $fiberClosureIdsMap[$fiberId], true)) {
                $fiberClosureIdsMap[$fiberId][] = $closureId;
            }
        }

        $connections = [];
        if ($odfPortIds || $oltPortIds || $onuPortIds || $fiberIds) {
            $connections = Connection::query()
                ->where(function ($query) use ($odfPortIds, $oltPortIds, $onuPortIds, $fiberIds) {
                    if ($odfPortIds) {
                        $query->orWhere(function ($q) use ($odfPortIds) {
                            $q->where('a_type', 'ODF_PORT')
                                ->whereIn('a_id', $odfPortIds);
                        })->orWhere(function ($q) use ($odfPortIds) {
                            $q->where('b_type', 'ODF_PORT')
                                ->whereIn('b_id', $odfPortIds);
                        });
                    }
                    if ($oltPortIds) {
                        $query->orWhere(function ($q) use ($oltPortIds) {
                            $q->where('a_type', 'OLT_PORT')
                                ->whereIn('a_id', $oltPortIds);
                        })->orWhere(function ($q) use ($oltPortIds) {
                            $q->where('b_type', 'OLT_PORT')
                                ->whereIn('b_id', $oltPortIds);
                        });
                    }
                    if ($onuPortIds) {
                        $query->orWhere(function ($q) use ($onuPortIds) {
                            $q->where('a_type', 'ONU_PORT')
                                ->whereIn('a_id', $onuPortIds);
                        })->orWhere(function ($q) use ($onuPortIds) {
                            $q->where('b_type', 'ONU_PORT')
                                ->whereIn('b_id', $onuPortIds);
                        });
                    }
                    if ($fiberIds) {
                        $query->orWhere(function ($q) use ($fiberIds) {
                            $q->where('a_type', 'FIBER')
                                ->whereIn('a_id', $fiberIds);
                        })->orWhere(function ($q) use ($fiberIds) {
                            $q->where('b_type', 'FIBER')
                                ->whereIn('b_id', $fiberIds);
                        });
                    }
                })
                ->get(['id', 'a_type', 'a_id', 'b_type', 'b_id', 'note', 'color'])
                ->map(function ($conn) {
                    return [
                        'id' => $conn->id,
                        'a_type' => $conn->a_type,
                        'a_id' => (int)$conn->a_id,
                        'b_type' => $conn->b_type,
                        'b_id' => (int)$conn->b_id,
                        'note' => $conn->note,
                        'color' => $conn->color,
                    ];
                })
                ->values();
        }

        return response()->json([
            'id' => $site->id,
            'name' => $site->name,
            'type' => $site->type,
            'description' => $site->description,
            'odfs' => $site->odfs->map(function ($odf) {
                return [
                    'id' => $odf->id,
                    'name' => $odf->name,
                    'location_note' => $odf->location_note,
                    'rack' => $odf->rack,
                    'u_position' => $odf->u_position,
                    'capacity_ports' => $odf->capacity_ports,
                    'notes' => $odf->notes,
                    'trays' => $odf->trays->map(function ($tray) {
                        return [
                            'id' => $tray->id,
                            'tray_no' => $tray->tray_no,
                            'sort_order' => $tray->sort_order,
                            'ports' => $tray->ports->map(fn($port) => [
                                'id' => $port->id,
                                'port_no' => $port->port_no,
                                'status' => $port->status,
                            ])->values(),
                        ];
                    })->values(),
                ];
            })->values(),
            'olts' => $site->olts->map(function ($olt) {
                $boards = $olt->relationLoaded('boards')
                    ? $olt->getRelation('boards')
                    : $olt->boards()->get();

                return [
                    'id' => $olt->id,
                    'name' => $olt->name,
                    'vendor' => $olt->vendor,
                    'model' => $olt->model,
                    'mgmt_ip' => $olt->mgmt_ip,
                    'rack' => $olt->rack,
                    'u_position' => $olt->u_position,
                    'status' => $olt->status,
                    'notes' => $olt->notes,
                    'boards' => collect($boards)->map(function ($board) {
                        $ports = $board->relationLoaded('ports')
                            ? $board->getRelation('ports')
                            : $board->ports()->get();

                        return [
                            'id' => $board->id,
                            'slot_number' => $board->slot_number,
                            'sort_order' => $board->sort_order,
                            'board_type' => $board->board_type,
                            'model' => $board->model,
                            'serial_number' => $board->serial_number,
                            'status' => $board->status,
                            'notes' => $board->notes,
                            'ports' => collect($ports)->map(fn($port) => [
                                'id' => $port->id,
                                'port_number' => $port->port_number,
                                'port_role' => $port->port_role,
                                'label' => $port->label,
                                'status' => $port->status,
                                'notes' => $port->notes,
                            ])->values(),
                        ];
                    })->values(),
                ];
            })->values(),
            'onus' => $site->onus->map(function ($onu) {
                $ports = $onu->relationLoaded('ports')
                    ? $onu->getRelation('ports')
                    : $onu->ports()->get();

                return [
                    'id' => $onu->id,
                    'name' => $onu->name,
                    'vendor' => $onu->vendor,
                    'model' => $onu->model,
                    'serial_number' => $onu->serial_number,
                    'mgmt_ip' => $onu->mgmt_ip,
                    'rack' => $onu->rack,
                    'u_position' => $onu->u_position,
                    'status' => $onu->status,
                    'notes' => $onu->notes,
                    'ports' => collect($ports)->map(fn($port) => [
                        'id' => $port->id,
                        'port_number' => $port->port_number,
                        'port_role' => $port->port_role,
                        'label' => $port->label,
                        'status' => $port->status,
                        'notes' => $port->notes,
                    ])->values(),
                ];
            })->values(),
            'cables' => $cables->map(function ($cable) use ($fiberClosureMap, $fiberClosureIdsMap) {
                $fibers = $cable->fibers->map(function ($fiber) use ($cable, $fiberClosureMap, $fiberClosureIdsMap) {
                    return [
                        'id' => $fiber->id,
                        'fiber_no' => $fiber->fiber_no,
                        'color' => $fiber->color,
                        'status' => $fiber->status,
                        'tube_id' => $fiber->tube_id,
                        'tube_no' => $fiber->tube ? $fiber->tube->tube_no : null,
                        'closure_id' => $fiberClosureMap[$fiber->id] ?? null,
                        'closure_ids' => $fiberClosureIdsMap[$fiber->id] ?? [],
                        'cable_id' => $cable->id,
                        'cable_name' => $cable->name,
                    ];
                })->values();

                return [
                    'id' => $cable->id,
                    'name' => $cable->name,
                    'fiber_count' => $cable->fiber_count,
                    'tube_count' => $cable->tube_count,
                    'a_type' => $cable->a_type,
                    'a_id' => $cable->a_id,
                    'b_type' => $cable->b_type,
                    'b_id' => $cable->b_id,
                    'fibers' => $fibers,
                ];
            })->values(),
            'connections' => $connections,
        ]);
    }

    public function update(Request $request, Site $site)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique('sites', 'name')->ignore($site->id)],
            'type' => ['sometimes', 'nullable', 'string', 'max:50'],
            'lng'  => ['required', 'numeric'],
            'lat'  => ['required', 'numeric'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ], [
            'lng.required' => 'lng is required',
            'lng.numeric' => 'lng must be numeric',
            'lat.required' => 'lat is required',
            'lat.numeric' => 'lat must be numeric',
        ]);

        $lng = (float)$data['lng'];
        $lat = (float)$data['lat'];

        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            $site->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt($lng, $lat) . "', 4326)");
        } else {
            $site->lng = $lng;
            $site->lat = $lat;
        }
        if (array_key_exists('description', $data)) {
            $site->description = $data['description'];
        }
        if (array_key_exists('name', $data)) {
            $name = trim((string) ($data['name'] ?? ''));
            if ($name !== '') {
                $site->name = $name;
            }
        }
        if (array_key_exists('type', $data)) {
            $site->type = $data['type'] ?: 'SITE';
        }

        $site->save();

        return response()->json(['ok' => true]);
    }

    public function destroy(Site $site)
    {
        Cable::deleteAttachedTo('SITE', $site->id);
        $portIds = DB::table('odf_ports')
            ->join('odf_trays', 'odf_trays.id', '=', 'odf_ports.tray_id')
            ->join('odfs', 'odfs.id', '=', 'odf_trays.odf_id')
            ->where('odfs.site_id', $site->id)
            ->pluck('odf_ports.id')
            ->all();

        Connection::deleteForTypeIds('ODF_PORT', $portIds);

        $oltPortIds = DB::table('olt_ports')
            ->join('olt_boards', 'olt_boards.id', '=', 'olt_ports.olt_board_id')
            ->join('olts', 'olts.id', '=', 'olt_boards.olt_id')
            ->where('olts.site_id', $site->id)
            ->pluck('olt_ports.id')
            ->all();

        Connection::deleteForTypeIds('OLT_PORT', $oltPortIds);
        $onuPortIds = DB::table('onu_ports')
            ->join('onus', 'onus.id', '=', 'onu_ports.onu_id')
            ->where('onus.site_id', $site->id)
            ->pluck('onu_ports.id')
            ->all();
        Connection::deleteForTypeIds('ONU_PORT', $onuPortIds);
        $site->delete();

        return response()->json(['ok' => true]);
    }
}
