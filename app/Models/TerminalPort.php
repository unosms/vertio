<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TerminalPort extends Model
{
    protected $fillable = ['building_id', 'port_no', 'label', 'status'];

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class, 'building_id');
    }

    public function fiberLink(): HasOne
    {
        return $this->hasOne(TerminalPortFiber::class, 'terminal_port_id');
    }
}
