<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SplitterPort extends Model
{
    protected $fillable = [
        'splitter_id',
        'port_no',
        'status',
        'customer_external_id',
        'customer_name',
        'customer_username',
        'customer_status',
        'customer_assigned_at',
        'customer_synced_at',
    ];

    protected $casts = [
        'customer_assigned_at' => 'datetime',
        'customer_synced_at' => 'datetime',
    ];

    public function splitter(): BelongsTo
    {
        return $this->belongsTo(Splitter::class);
    }
}
