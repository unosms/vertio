<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OltPort extends Model
{
    protected $fillable = [
        'olt_board_id',
        'port_number',
        'port_role',
        'label',
        'status',
        'notes',
    ];

    public function board(): BelongsTo
    {
        return $this->belongsTo(OltBoard::class, 'olt_board_id');
    }
}
