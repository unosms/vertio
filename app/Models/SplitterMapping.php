<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SplitterMapping extends Model
{
    protected $fillable = [
        'splitter_id',
        'input_port_id',
        'output_port_id',
        'input_fiber_id',
        'output_fiber_id',
        'status',
        'notes',
    ];

    public function splitter(): BelongsTo
    {
        return $this->belongsTo(Splitter::class, 'splitter_id');
    }

    public function inputPort(): BelongsTo
    {
        return $this->belongsTo(SplitterPort::class, 'input_port_id');
    }

    public function outputPort(): BelongsTo
    {
        return $this->belongsTo(SplitterPort::class, 'output_port_id');
    }

    public function inputFiber(): BelongsTo
    {
        return $this->belongsTo(Fiber::class, 'input_fiber_id');
    }

    public function outputFiber(): BelongsTo
    {
        return $this->belongsTo(Fiber::class, 'output_fiber_id');
    }
}
