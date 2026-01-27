<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoxPortFiber extends Model
{
    protected $fillable = ['box_port_id', 'fiber_id', 'status', 'notes'];

    public function boxPort(): BelongsTo
    {
        return $this->belongsTo(BoxPort::class, 'box_port_id');
    }

    public function fiber(): BelongsTo
    {
        return $this->belongsTo(Fiber::class, 'fiber_id');
    }
}
