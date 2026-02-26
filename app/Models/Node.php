<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Node extends Model
{
    protected $table = 'nodes';

    protected $fillable = [
        'type',
        'name',
        'legacy_type',
        'legacy_id',
        'geometry',
        'metadata',
    ];

    protected $casts = [
        'geometry' => 'array',
        'metadata' => 'array',
    ];

    public function boxes(): HasMany
    {
        return $this->hasMany(Box::class, 'node_id');
    }

    public static function findByLegacy(string $legacyType, int $legacyId): ?self
    {
        $type = strtoupper(trim($legacyType));
        if ($type === '' || $legacyId <= 0) {
            return null;
        }

        return static::query()
            ->where('legacy_type', $type)
            ->where('legacy_id', $legacyId)
            ->first();
    }

    public static function upsertLegacy(
        string $legacyType,
        int $legacyId,
        string $name,
        ?array $geometry = null,
        ?array $metadata = null,
    ): self {
        $type = strtoupper(trim($legacyType));
        $record = static::query()->firstOrNew([
            'legacy_type' => $type,
            'legacy_id' => $legacyId,
        ]);
        $record->type = $type;
        $record->name = trim($name) !== '' ? trim($name) : ($type . '-' . $legacyId);
        $record->geometry = $geometry ?: null;
        $record->metadata = $metadata ?: null;
        $record->save();

        return $record;
    }
}

