<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Fiber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FiberLifecycleController extends Controller
{
    public function show(Fiber $fiber)
    {
        if (!Schema::hasTable('fiber_lifecycle_events')) {
            return response()->json([
                'fiber_id' => (int) $fiber->id,
                'events' => [],
            ]);
        }

        $rows = DB::table('fiber_lifecycle_events')
            ->where('fiber_id', (int) $fiber->id)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get([
                'id',
                'fiber_id',
                'cable_id',
                'event_type',
                'asset_type',
                'asset_id',
                'closure_id',
                'meta',
                'occurred_at',
                'created_at',
                'updated_at',
            ]);

        if ($rows->isEmpty()) {
            return response()->json([
                'fiber_id' => (int) $fiber->id,
                'events' => [],
            ]);
        }

        $cableNames = $this->loadNameMap(
            'cables',
            $rows->pluck('cable_id')
                ->map(fn($id) => (int) $id)
                ->filter(fn($id) => $id > 0)
                ->unique()
                ->values()
                ->all(),
        );

        $closureNames = $this->loadNameMap(
            'closures',
            $rows->pluck('closure_id')
                ->map(fn($id) => (int) $id)
                ->filter(fn($id) => $id > 0)
                ->unique()
                ->values()
                ->all(),
        );

        $assetIdsByType = [
            'SITE' => [],
            'TOWER' => [],
            'MANHOLE' => [],
            'BUILDING' => [],
        ];
        foreach ($rows as $row) {
            $type = strtoupper(trim((string) ($row->asset_type ?? '')));
            $id = (int) ($row->asset_id ?? 0);
            if ($id <= 0 || !array_key_exists($type, $assetIdsByType)) {
                continue;
            }
            if (!in_array($id, $assetIdsByType[$type], true)) {
                $assetIdsByType[$type][] = $id;
            }
        }

        $assetNamesByType = [
            'SITE' => $this->loadNameMap('sites', $assetIdsByType['SITE']),
            'TOWER' => $this->loadNameMap('towers', $assetIdsByType['TOWER']),
            'MANHOLE' => $this->loadNameMap('manholes', $assetIdsByType['MANHOLE']),
            'BUILDING' => $this->loadNameMap('buildings', $assetIdsByType['BUILDING']),
        ];

        $events = $rows->map(function ($row) use ($cableNames, $closureNames, $assetNamesByType) {
            $assetType = strtoupper(trim((string) ($row->asset_type ?? '')));
            $assetId = (int) ($row->asset_id ?? 0);
            $cableId = (int) ($row->cable_id ?? 0);
            $closureId = (int) ($row->closure_id ?? 0);

            return [
                'id' => (int) $row->id,
                'fiber_id' => (int) $row->fiber_id,
                'event_type' => strtoupper(trim((string) ($row->event_type ?? ''))),
                'cable' => [
                    'id' => $cableId > 0 ? $cableId : null,
                    'name' => $cableId > 0 ? ($cableNames[$cableId] ?? null) : null,
                ],
                'asset' => [
                    'type' => $assetType !== '' ? $assetType : null,
                    'id' => $assetId > 0 ? $assetId : null,
                    'name' => $assetId > 0
                        ? ($assetNamesByType[$assetType][$assetId] ?? null)
                        : null,
                ],
                'closure' => [
                    'id' => $closureId > 0 ? $closureId : null,
                    'name' => $closureId > 0 ? ($closureNames[$closureId] ?? null) : null,
                ],
                'meta' => $this->decodeJsonObject($row->meta),
                'occurred_at' => $row->occurred_at,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        })->values();

        return response()->json([
            'fiber_id' => (int) $fiber->id,
            'events' => $events,
        ]);
    }

    private function loadNameMap(string $table, array $ids): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map(fn($id) => (int) $id, $ids),
            fn($id) => $id > 0,
        )));
        if (!$cleanIds) {
            return [];
        }

        return DB::table($table)
            ->whereIn('id', $cleanIds)
            ->pluck('name', 'id')
            ->map(fn($name) => (string) $name)
            ->all();
    }

    private function decodeJsonObject($value): ?array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value)) {
            return null;
        }
        $text = trim($value);
        if ($text === '') {
            return null;
        }
        $decoded = json_decode($text, true);
        return is_array($decoded) ? $decoded : null;
    }
}
