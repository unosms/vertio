<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CableFiberVisibilityService
{
    private ?bool $hasLifecycleTable = null;

    private array $incomingSequenceCache = [];

    private array $cableLifecycleCache = [];

    private array $arrivalSetCache = [];

    public function filterFibersForAsset(
        $fibers,
        int $cableId,
        string $assetType,
        int $assetId
    ): Collection {
        $collection = $fibers instanceof Collection ? $fibers : collect($fibers);
        if ($collection->isEmpty() || $cableId <= 0 || $assetId <= 0) {
            return $collection->values();
        }

        $normalizedAssetType = strtoupper(trim($assetType));
        if ($normalizedAssetType === '') {
            return $collection->values();
        }

        $incomingSequence = $this->incomingSequenceForAsset(
            $cableId,
            $normalizedAssetType,
            $assetId,
        );
        if ($incomingSequence === null || $incomingSequence <= 1) {
            return $collection->values();
        }

        if (!$this->lifecycleTableExists() || !$this->cableHasLifecycleEvents($cableId)) {
            return $collection->values();
        }

        $arrivalSet = $this->arrivalFiberIdSet($cableId, $normalizedAssetType, $assetId);

        return $collection
            ->filter(function ($fiber) use ($arrivalSet) {
                $fiberId = (int) data_get($fiber, 'id', 0);
                return $fiberId > 0 && isset($arrivalSet[$fiberId]);
            })
            ->values();
    }

    private function lifecycleTableExists(): bool
    {
        if ($this->hasLifecycleTable === null) {
            $this->hasLifecycleTable = Schema::hasTable('fiber_lifecycle_events');
        }

        return $this->hasLifecycleTable;
    }

    private function incomingSequenceForAsset(
        int $cableId,
        string $assetType,
        int $assetId
    ): ?int {
        $cacheKey = $cableId . ':' . $assetType . ':' . $assetId;
        if (array_key_exists($cacheKey, $this->incomingSequenceCache)) {
            return $this->incomingSequenceCache[$cacheKey];
        }

        $sequence = DB::table('cable_segments')
            ->where('cable_id', $cableId)
            ->where('to_type', $assetType)
            ->where('to_id', $assetId)
            ->orderByDesc('sequence')
            ->value('sequence');

        $this->incomingSequenceCache[$cacheKey] = is_numeric($sequence)
            ? (int) $sequence
            : null;

        return $this->incomingSequenceCache[$cacheKey];
    }

    private function cableHasLifecycleEvents(int $cableId): bool
    {
        if (array_key_exists($cableId, $this->cableLifecycleCache)) {
            return $this->cableLifecycleCache[$cableId];
        }

        $this->cableLifecycleCache[$cableId] = DB::table('fiber_lifecycle_events')
            ->where('cable_id', $cableId)
            ->exists();

        return $this->cableLifecycleCache[$cableId];
    }

    private function arrivalFiberIdSet(int $cableId, string $assetType, int $assetId): array
    {
        $cacheKey = $cableId . ':' . $assetType . ':' . $assetId;
        if (array_key_exists($cacheKey, $this->arrivalSetCache)) {
            return $this->arrivalSetCache[$cacheKey];
        }

        $fiberIds = DB::table('fiber_lifecycle_events')
            ->where('cable_id', $cableId)
            ->where('event_type', 'CONTINUE_ARRIVED')
            ->where('asset_type', $assetType)
            ->where('asset_id', $assetId)
            ->pluck('fiber_id')
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->values()
            ->all();

        $this->arrivalSetCache[$cacheKey] = array_fill_keys($fiberIds, true);

        return $this->arrivalSetCache[$cacheKey];
    }
}
