<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
}
