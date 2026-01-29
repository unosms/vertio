<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Connection;

class Cable extends Model
{
    protected $fillable = [
        'name',
        'fiber_count',
        'tube_count',
        'cable_type',
        'status',
        'owner',
        'tenant',
        'a_type',
        'a_id',
        'b_type',
        'b_id'
    ];

    public function tubes(): HasMany
    {
        return $this->hasMany(Tube::class);
    }
    public function fibers(): HasMany
    {
        return $this->hasMany(Fiber::class);
    }

    public function segments(): HasMany
    {
        return $this->hasMany(CableSegment::class);
    }

    public static function deleteAttachedTo(string $type, int $id): void
    {
        $assetType = strtoupper($type);
        $cables = self::query()
            ->where(function ($query) use ($assetType, $id) {
                $query->where('a_type', $assetType)->where('a_id', $id);
            })
            ->orWhere(function ($query) use ($assetType, $id) {
                $query->where('b_type', $assetType)->where('b_id', $id);
            })
            ->get();

        foreach ($cables as $cable) {
            $fiberIds = $cable->fibers()->pluck('id')->all();
            Connection::deleteForTypeIds('FIBER', $fiberIds);
            $cable->delete();
        }
    }
}
