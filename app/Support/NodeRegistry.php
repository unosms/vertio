<?php

namespace App\Support;

use App\Models\Node;

class NodeRegistry
{
    public static function syncLegacyNode(
        string $legacyType,
        int $legacyId,
        ?string $name,
        ?float $lng = null,
        ?float $lat = null,
        array $metadata = [],
    ): ?Node {
        $type = strtoupper(trim($legacyType));
        if ($type === '' || $legacyId <= 0) {
            return null;
        }

        $geometry = null;
        if ($lng !== null && $lat !== null) {
            $geometry = [
                'type' => 'Point',
                'coordinates' => [$lng, $lat],
            ];
        }

        return Node::upsertLegacy(
            $type,
            $legacyId,
            trim((string) $name),
            $geometry,
            $metadata ?: null,
        );
    }

    public static function deleteLegacyNode(string $legacyType, int $legacyId): void
    {
        $type = strtoupper(trim($legacyType));
        if ($type === '' || $legacyId <= 0) {
            return;
        }

        Node::query()
            ->where('legacy_type', $type)
            ->where('legacy_id', $legacyId)
            ->delete();
    }
}

