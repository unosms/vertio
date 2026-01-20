<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OltBoard extends Model
{
    protected $fillable = [
        'olt_id',
        'slot_number',
        'sort_order',
        'board_type',
        'model',
        'serial_number',
        'status',
        'notes',
    ];

    public function olt(): BelongsTo
    {
        return $this->belongsTo(Olt::class);
    }

    public function ports(): HasMany
    {
        return $this->hasMany(OltPort::class, 'olt_board_id')->orderBy('port_number');
    }
}
