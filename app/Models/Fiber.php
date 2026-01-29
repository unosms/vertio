<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Fiber extends Model
{
    protected $fillable = ['cable_id', 'tube_id', 'fiber_no', 'color', 'status'];

    public function cable(): BelongsTo
    {
        return $this->belongsTo(Cable::class);
    }

    public function tube(): BelongsTo
    {
        return $this->belongsTo(Tube::class);
    }

    public function closures(): BelongsToMany
    {
        return $this->belongsToMany(ManholeClosure::class, 'closure_fibers', 'fiber_id', 'closure_id')
            ->withTimestamps();
    }
}
