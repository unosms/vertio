<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnuPort extends Model
{
    protected $fillable = [
        'onu_id',
        'port_number',
        'port_role',
        'label',
        'status',
        'notes',
    ];

    public function onu(): BelongsTo
    {
        return $this->belongsTo(Onu::class);
    }
}
