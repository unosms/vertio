<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class ManholeClosure extends Model
{
    protected $table = 'closures';

    protected $fillable = [
        'manhole_id',
        'tower_id',
        'building_id',
        'name',
        'type',
        'status',
        'owner',
        'tenant',
    ];

    protected $attributes = [
        'type' => 'FSB',
    ];

    public static function nextNameForType(string $type): string
    {
        $normalized = strtoupper(trim($type ?: 'FSB'));
        $prefix = 'BX-' . $normalized . '-';
        $names = DB::table('closures')
            ->where('type', $normalized)
            ->where('name', 'like', $prefix . '%')
            ->pluck('name')
            ->all();

        $max = 0;
        foreach ($names as $name) {
            $candidate = trim((string) $name);
            if (preg_match('/^' . preg_quote($prefix, '/') . '(\\d+)$/i', $candidate, $match)) {
                $num = (int) $match[1];
                if ($num > $max) {
                    $max = $num;
                }
            }
        }

        $next = $max + 1;
        $width = max(3, strlen((string) $next));
        return $prefix . str_pad((string) $next, $width, '0', STR_PAD_LEFT);
    }

    public function manhole(): BelongsTo
    {
        return $this->belongsTo(Manhole::class);
    }

    public function tower(): BelongsTo
    {
        return $this->belongsTo(Tower::class);
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function splitters(): HasMany
    {
        return $this->hasMany(Splitter::class, 'closure_id')->orderBy('id');
    }

    public function fibers(): BelongsToMany
    {
        return $this->belongsToMany(Fiber::class, 'closure_fibers', 'closure_id', 'fiber_id')
            ->withTimestamps();
    }

    public function trays(): HasMany
    {
        return $this->hasMany(ClosureTray::class, 'closure_id');
    }

    public function boxPorts(): HasMany
    {
        return $this->hasMany(BoxPort::class, 'closure_id');
    }
}
