<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManholeClosure extends Model
{
    protected $table = 'closures';

    protected $fillable = ['manhole_id', 'tower_id', 'building_id', 'name'];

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
}
