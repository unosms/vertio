<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TerminalPortFiber extends Model
{
    protected $fillable = ['terminal_port_id', 'fiber_id', 'status', 'notes'];

    public function terminalPort(): BelongsTo
    {
        return $this->belongsTo(TerminalPort::class, 'terminal_port_id');
    }

    public function fiber(): BelongsTo
    {
        return $this->belongsTo(Fiber::class, 'fiber_id');
    }
}
